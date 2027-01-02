<?php
namespace Opencart\System\Library\Extension\OcnSearch;

/**
 * Settings of the quick search. One place for the defaults and ranges, shared by the editor, the storefront and the migration.
 * The defaults are the values AI Simple 4.1.6.0 used: suggestions on, six products, no history of searches.
 */
final class Search {
	public const GROUP = 'other_search';
	public const PRODUCTS_EVENT = 'ocn_search_products';
	public const TOTAL_EVENT = 'ocn_search_total';
	public const VIEW_BEFORE_EVENT = 'ocn_search_view_before';
	public const VIEW_AFTER_EVENT = 'ocn_search_view_after';
	public const HEADER_EVENT = 'ocn_search_header';

	/** Event code => [trigger, action method of catalog/controller/event/search]. */
	public const EVENTS = [
		self::PRODUCTS_EVENT    => ['catalog/model/catalog/product.getProducts/before', 'products'],
		self::TOTAL_EVENT       => ['catalog/model/catalog/product.getTotalProducts/before', 'products'],
		self::VIEW_BEFORE_EVENT => ['catalog/view/product/search/before', 'viewBefore'],
		self::VIEW_AFTER_EVENT  => ['catalog/view/product/search/after', 'viewAfter'],
		self::HEADER_EVENT      => ['catalog/view/common/header/after', 'header']
	];

	/** Name without the group prefix => default. status: the whole package (smart results and suggestions), suggest: dropdown under the field. */
	public const DEFAULTS = ['status' => 1, 'suggest' => 1, 'history' => 0, 'miss_report' => 0, 'limit' => 6];

	public const SWITCHES = ['status', 'suggest', 'history', 'miss_report'];

	/** Name => [min, max] of the numeric settings. */
	public const RANGES = ['limit' => [1, 10]];
	public const DICTIONARIES = ['ru-ru' => 'synonyms_ru', 'en-gb' => 'synonyms_en'];
	public const DICTIONARY_LIMIT = 12000;

	/** @return array<string, int> */
	public static function defaultSettings(): array {
		$result = [];

		foreach (self::DEFAULTS as $key => $value) {
			$result[self::GROUP . '_' . $key] = $value;
		}

		return $result;
	}

	/**
	 * Settings from stored values keyed with the group prefix. Anything missing or out of range falls back to the default.
	 *
	 * @param array<string, mixed> $stored
	 *
	 * @return array<string, int|string>
	 */
	public static function fromStored(array $stored): array {
		$result = [];

		foreach (self::DEFAULTS as $key => $default) {
			$value = $stored[self::GROUP . '_' . $key] ?? null;

			if (in_array($key, self::SWITCHES, true)) {
				$result[$key] = $value === null || $value === '' ? $default : (int)!empty($value);
			} else {
				[$min, $max] = self::RANGES[$key];
				$result[$key] = is_numeric($value) && (string)(int)$value === (string)$value && $value >= $min && $value <= $max ? (int)$value : $default;
			}
		}

		foreach (self::DICTIONARIES as $key) {
			$value = $stored[self::GROUP . '_' . $key] ?? '';
			$result[$key] = is_string($value) ? $value : '';
		}

		return $result;
	}

	/**
	 * One group per line, with 2–5 equivalent terms separated by a pipe.
	 * Return null for an invalid dictionary, or a map of normalized terms to their alternatives.
	 */
	public static function dictionary(string $text): ?array {
		if (strlen($text) > self::DICTIONARY_LIMIT || !mb_check_encoding($text, 'UTF-8')) return null;
		$lines = preg_split('/\R/u', $text);
		$groups = [];
		$count = 0;
		foreach ($lines as $line) {
			if (trim($line) === '') continue;
			$terms = array_map(self::normalize(...), explode('|', $line));
			if (++$count > 100 || count($terms) < 2 || count($terms) > 5 || count(array_unique($terms)) !== count($terms)) return null;
			foreach ($terms as $term) {
				if (!preg_match('/^[^\p{C}|]{2,128}$/uD', $term) || isset($groups[$term])) return null;
				$groups[$term] = array_values(array_diff($terms, [$term]));
			}
		}
		return $groups;
	}

	public static function normalize(string $term): string {
		return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $term)), 'UTF-8');
	}

	public static function alternatives(array $dictionary, string $query): array {
		$key = self::normalize(html_entity_decode($query, ENT_QUOTES, 'UTF-8'));
		return array_map(fn(string $term) => htmlspecialchars($term, ENT_COMPAT, 'UTF-8'), $dictionary[$key] ?? []);
	}

	/**
	 * Names of invalid switches, numeric settings and dictionaries.
	 *
	 * @param array<string, mixed> $stored keyed with the group prefix
	 *
	 * @return list<string>
	 */
	public static function invalid(array $stored): array {
		$result = [];

		foreach (self::SWITCHES as $key) {
			$value = $stored[self::GROUP . '_' . $key] ?? ($key === 'miss_report' ? '0' : '');
			if (!is_scalar($value) || !in_array((string)$value, ['0', '1'], true)) {
				$result[] = $key;
			}
		}

		foreach (self::RANGES as $key => [$min, $max]) {
			$value = $stored[self::GROUP . '_' . $key] ?? null;

			if (!is_scalar($value) || !preg_match('/^\d{1,3}$/D', (string)$value) || (int)$value < $min || (int)$value > $max) {
				$result[] = $key;
			}
		}

		foreach (self::DICTIONARIES as $key) {
			$value = $stored[self::GROUP . '_' . $key] ?? '';
			if (!is_string($value) || self::dictionary($value) === null) $result[] = $key;
		}

		return $result;
	}
}
