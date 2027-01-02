<?php
namespace Opencart\Admin\Controller\Extension\OcnSearch\Other;

use Opencart\System\Library\Extension\OcnSearch\Search as Settings;
use Opencart\System\Library\Extension\OcnSearch\Report;

require_once DIR_EXTENSION . 'ocn_search/system/library/search.php';
require_once DIR_EXTENSION . 'ocn_search/system/library/report.php';

/**
 * Class Search
 *
 * Settings of the quick search (Extensions > Extensions > Other).
 *
 * @package Opencart\Admin\Controller\Extension\OcnSearch\Other
 */
class Search extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_search/other/search';
	// AI Simple 4.1.6.0 kept no history for this module: its three values lived in the theme settings and the migration copies them.
	private const HISTORY_KIND = 'search';
	private const HISTORY_SOURCE = ['type' => 'setting', 'group' => Settings::GROUP, 'stores' => false,
		'ignore' => ['other_search_miss_report']];
	private const SETUP = ['legacy_kinds' => []];

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_search/kit/settings_history');

		$modify = $this->user->hasPermission('modify', self::ROUTE);
		if ($modify) {
			// Finishes the setup after files were replaced in place: events, settings of AI Simple, defaults, the menu.
			$this->load->model('extension/ocn_search/kit/setup');
			$this->model_extension_ocn_search_kit_setup->ensure(self::SETUP);
			$this->setup();
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$back = $this->url->link('marketplace/extension', $token . '&type=other', true);
		$data['parents'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)],
			['text' => $this->language->get('text_extension'), 'href' => $back]
		];
		$data['save'] = $this->url->link(self::ROUTE . '.save', $token, true);
		$data['return_url'] = $back;

		$this->load->model('setting/setting');

		$data += Settings::fromStored($this->model_setting_setting->getSetting(Settings::GROUP, 0));
		$data['limits'] = range(Settings::RANGES['limit'][0], Settings::RANGES['limit'][1]);
		$data['report_modify'] = $modify;
		$data['misses'] = [];
		$report = new Report($this->db);
		$available = $report->exists();
		foreach (Settings::DICTIONARIES as $language => $dictionary) {
			$data['misses'][$dictionary] = $available ? $report->top($language) : [];
		}

		$this->load->model('extension/ocn_search/kit/version');
		$data['version_panel'] = $this->model_extension_ocn_search_kit_version->panel(self::ROUTE);

		$view = DIR_EXTENSION . 'ocn_search/admin/view/';
		$data['script_revision'] = filemtime($view . 'javascript/search.js');
		$data['settings_history_revision'] = filemtime($view . 'javascript/kit/settings-history.js');
		$data['settings_history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $token);
		$this->document->addStyle('../extension/ocn_search/admin/view/stylesheet/search.css?v=' . filemtime($view . 'stylesheet/search.css'));
		$this->document->addStyle('../extension/ocn_search/admin/view/stylesheet/kit/settings-history.css?v=' . filemtime($view . 'stylesheet/kit/settings-history.css'));

		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_search/system/library/kit/notice.php')(
			(string)$this->config->get('config_language_admin'), $this->registry, self::ROUTE
		);
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$kit = 'extension/ocn_search/kit/';
		$data['heading_title'] = $this->language->get('heading_title');
		$data['content_id'] = 'ocn-search-editor';
		$data['actions'] = $this->load->view($kit . 'ui_actions', [
			'form' => 'form-ocn-search',
			'leading' => $this->load->view(self::ROUTE . '_controls', ['part' => 'status', 'status' => $data['status'], 'modify' => $modify]),
			'actions' => $modify ? $this->load->view(self::ROUTE . '_controls', ['part' => 'reset']) : '',
			'save' => $modify ? $this->language->get('button_save') : '',
			'save_close' => $modify ? $this->language->get('button_save_close') : '',
			'back' => $back,
			'back_label' => $this->language->get('button_cancel')
		]);
		$data['dialogs'] = $modify ? $this->load->view($kit . 'ui_dialog', [
			'id' => 'ocn-search-discard',
			'title' => $this->language->get('text_discard_title'),
			'message' => $this->language->get('text_discard_message'),
			'close_label' => $this->language->get('button_discard_close'),
			'cancel_label' => $this->language->get('button_keep_editing'),
			'actions' => $this->load->view(self::ROUTE . '_controls', ['part' => 'discard'])
		]) : '';
		$data['panel'] = $this->load->view(self::ROUTE, $data);
		$this->response->setOutput($this->load->view($kit . 'ui_page', $data));
	}

	public function noticePreference(): void {
		require_once DIR_EXTENSION . 'ocn_search/system/library/kit/notice_preference.php';
		\Opencart\System\Library\Extension\OcnSearch\Kit\NoticePreference::respond($this->registry, self::ROUTE);
	}

	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));
			return;
		}

		$post = $this->request->post;
		$settings = [];

		foreach (Settings::SWITCHES as $key) {
			$settings[Settings::GROUP . '_' . $key] = !empty($post[$key]) ? '1' : '0';
		}

		foreach (array_keys(Settings::RANGES) as $key) {
			$settings[Settings::GROUP . '_' . $key] = is_scalar($post[$key] ?? null) ? trim((string)$post[$key]) : '';
		}

		$this->load->model('setting/setting');
		$previous = $this->model_setting_setting->getSetting(Settings::GROUP, 0);
		$reportKey = Settings::GROUP . '_miss_report';
		if (!array_key_exists('miss_report', $post)) $settings[$reportKey] = $previous[$reportKey] ?? '0';
		foreach (Settings::DICTIONARIES as $key) {
			$name = Settings::GROUP . '_' . $key;
			if (array_key_exists($key, $post)) {
				$settings[$name] = is_string($post[$key]) ? html_entity_decode($post[$key], ENT_QUOTES, 'UTF-8') : $post[$key];
			} elseif (isset($previous[$name])) {
				$settings[$name] = $previous[$name];
			}
		}

		foreach (Settings::invalid($settings) as $key) {
			$json['error'][$key] = in_array($key, Settings::DICTIONARIES, true)
				? sprintf($this->language->get('error_dictionary'), $this->language->get('entry_' . $key), Settings::DICTIONARY_LIMIT)
				: sprintf($this->language->get('error_range'), Settings::RANGES[$key][0] ?? 0, Settings::RANGES[$key][1] ?? 1);
		}

		if (!$json && $settings[$reportKey] === '1') {
			try {
				(new Report($this->db))->install();
			} catch (\Exception) {
				$json['error']['miss_report'] = $this->language->get('error_report_storage');
			}
		}

		if (!$json) {
			$this->load->model('extension/ocn_search/kit/settings_history');

			$before = $this->model_extension_ocn_search_kit_settings_history->read(self::HISTORY_KIND, 0, self::HISTORY_SOURCE);

			foreach (array_keys(Settings::RANGES) as $key) {
				$settings[Settings::GROUP . '_' . $key] = (string)(int)$settings[Settings::GROUP . '_' . $key];
			}

			$this->model_setting_setting->editSetting(Settings::GROUP, $settings, 0);
			$this->model_extension_ocn_search_kit_settings_history->record(self::HISTORY_KIND, 0, $before, self::HISTORY_SOURCE);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function settingsHistory(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_search/kit/settings_history');
		$this->model_extension_ocn_search_kit_settings_history->handle(self::HISTORY_KIND, self::HISTORY_SOURCE + [
			// A restored copy must pass the same checks as the form.
			'validate' => fn(array $data, int $id): array => Settings::invalid($data) ? [$this->language->get('error_restore')] : [],
			'write' => function (array $data, int $id): void {
				$this->load->model('setting/setting');
				$key = Settings::GROUP . '_miss_report';
				$current = $this->model_setting_setting->getSetting(Settings::GROUP, $id);
				// Restoring a dictionary does not change the operator's reporting choice.
				$data[$key] = $current[$key] ?? '0';
				$this->model_setting_setting->editSetting(Settings::GROUP, $data, $id);
			}
		]);
	}

	public function release(): void {
		$this->load->model('extension/ocn_search/kit/version');
		$this->model_extension_ocn_search_kit_version->endpoint(self::ROUTE);
	}

	/** Called by Extensions > Extensions > Other after OpenCart registered the extension and granted the route to the user's group. */
	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/other')) {
			$this->load->model('extension/ocn_search/kit/setup');
			$this->model_extension_ocn_search_kit_setup->install(self::SETUP);
			$this->setup();
		}
	}

	/** OpenCart has already deleted the settings of the package. The settings of AI Simple stay. */
	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/other')) {
			$this->load->model('setting/event');

			foreach (array_keys(Settings::EVENTS) as $code) {
				$this->model_setting_event->deleteEventByCode($code);
			}
			(new Report($this->db))->uninstall();

			$this->load->model('extension/ocn_search/kit/setup');
			$this->model_extension_ocn_search_kit_setup->uninstall();
		}
	}

	/** Storefront events, settings of AI Simple and defaults. Idempotent: install() and every open of the editor run it. */
	private function setup(): void {
		$this->load->model('setting/event');

		foreach (Settings::EVENTS as $code => [$trigger, $method]) {
			if (!$this->model_setting_event->getEventByCode($code)) {
				$this->model_setting_event->addEvent([
					'code'        => $code,
					'description' => 'OCN Search: ' . $trigger,
					'trigger'     => $trigger,
					'action'      => 'extension/ocn_search/event/search.' . $method,
					'status'      => 1,
					'sort_order'  => 0
				]);
			}
		}

		$this->load->model('extension/ocn_search/migrate');
		$this->model_extension_ocn_search_migrate->run();

		$this->load->model('setting/setting');

		if (!$this->model_setting_setting->getSetting(Settings::GROUP, 0)) {
			$this->model_setting_setting->editSetting(Settings::GROUP, array_map('strval', Settings::defaultSettings()), 0);
		}
	}
}
