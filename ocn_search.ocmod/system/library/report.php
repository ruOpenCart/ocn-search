<?php
namespace Opencart\System\Library\Extension\OcnSearch;

/** Aggregate missed searches by language, normalized query and UTC day. */
final class Report {
	private const DAYS = 30;
	private const LIMIT = 100;
	private const TABLE = DB_PREFIX . 'ocn_search_misses';

	public function __construct(private object $db) {
	}

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`language` CHAR(5) CHARACTER SET ascii NOT NULL,
			`day` DATE NOT NULL,
			`term` VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
			`hits` INT UNSIGNED NOT NULL,
			PRIMARY KEY (`language`, `day`, `term`),
			KEY `expiry` (`day`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . self::TABLE . "`");
	}

	public function exists(): bool {
		return (bool)$this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
			AND TABLE_NAME='" . $this->db->escape(self::TABLE) . "'")->row;
	}

	public function record(string $language, string $search): void {
		if (!isset(Search::DICTIONARIES[$language])) return;
		$term = Search::normalize(html_entity_decode($search, ENT_QUOTES, 'UTF-8'));
		// Skip apparent contact details, URLs and terms that cannot be used in the dictionary.
		if (!preg_match('/^[^\p{C}|@<>]{2,128}$/uD', $term)
			|| preg_match('~(?:https?://|www\.|(?:\d[().+\s-]*){7,})~iu', $term)) return;

		$this->db->query("INSERT INTO `" . self::TABLE . "` (`language`, `day`, `term`, `hits`)
			VALUES ('" . $this->db->escape($language) . "', UTC_DATE(), '" . $this->db->escape($term) . "', 1)
			ON DUPLICATE KEY UPDATE `hits` = LEAST(`hits` + 1, 4294967295)");
		$this->db->query("DELETE FROM `" . self::TABLE . "` WHERE `day` < " . self::firstDay() . " LIMIT 100");
	}

	public function top(string $language): array {
		return $this->db->query("SELECT `term`, SUM(`hits`) AS `hits` FROM `" . self::TABLE . "`
			WHERE `language`='" . $this->db->escape($language) . "' AND `day` >= " . self::firstDay() . "
			GROUP BY `term` ORDER BY `hits` DESC, `term` LIMIT " . self::LIMIT)->rows;
	}

	private static function firstDay(): string {
		return 'UTC_DATE() - INTERVAL ' . (self::DAYS - 1) . ' DAY';
	}
}
