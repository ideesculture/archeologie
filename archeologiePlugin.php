<?php
/**
 * archeologie: functions for the places where archaeological collections arrive.
 * First version: total volume of the containers of each operation, computed in the background.
 *
 * Copyright (C) 2026 idéesculture. This program is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License, version 3, as published by the
 * Free Software Foundation. It is distributed WITHOUT ANY WARRANTY. See the LICENSE file.
 */
class archeologiePlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	/** @var bool the flagged operations are already set to be recomputed at the end of this request */
	private static $s_after_response = false;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Archaeology: volume of the operations');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('archeologie')) { IdC::registerFile('archeologie', $plugin_path.'/conf/archeologie_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/archeologie.conf overrides conf/archeologie.conf key by key, lists as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/archeologie.conf');
		$local = file_exists($path.'/conf/local/archeologie.conf') ? Configuration::load($path.'/conf/local/archeologie.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$list = fn($key) => array_values(array_filter(array_map('strval', ($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: [])), 'strlen'));
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'operation_types' => $list('operation_types'), 'operation_relationship' => $scalar('operation_relationship'),
			'place_column' => (bool)$scalar('place_column'), 'place_relationship' => $scalar('place_relationship'), 'year_element' => $scalar('year_element'),
			'dirty_after_save' => (int)$scalar('dirty_after_save'), 'dirty_per_run' => (int)($scalar('dirty_per_run') ?: 500),
			'full_run_hour' => min(23, max(0, (int)$scalar('full_run_hour'))), 'check_each_run' => (bool)$scalar('check_each_run')
		];
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	# What changes the volume of an operation
	# -------------------------------------------------------
	/** Nothing is computed here: the operations concerned are flagged, and recomputed after the response or by the periodic task */
	private function changed($instance) : void {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($instance instanceof BaseModel) || !$instance->getPrimaryKey()) { return; }
		try {
			require_once($this->ops_plugin_path.'/lib/Archeologie.php');
			if (!Archeologie::installed() || !($o_occupation = Archeologie::occupation())) { return; }
			$o_engine = new Archeologie($settings);
			$table = $instance->tableName();
			$operations = [];
			$container = function(int $object_id) use ($o_occupation) : bool {
				$qr = (new Db())->query("SELECT type_id FROM ca_objects WHERE object_id = ?", [$object_id]);
				return $qr->nextRow() && $o_occupation->isContainerType((int)$qr->get('type_id'));
			};
			if ($table === 'ca_objects_x_collections') {
				// a container is related to an operation
				if ($container((int)$instance->get('object_id'))) { $operations = [(int)$instance->get('collection_id')]; }
			} elseif ($table === 'ca_objects_x_objects') {
				// a container goes into another one, or leaves it
				if ((int)$instance->get('type_id') === $o_occupation->contentTypeId()) {
					foreach ([(int)$instance->get('object_left_id'), (int)$instance->get('object_right_id')] as $id) { if ($container($id)) { $operations = array_merge($operations, $o_engine->operationsOf($id)); } }
				}
			} elseif ($table === 'ca_objects') {
				// its measures may have been edited
				if ($o_occupation->isContainerType((int)$instance->get('type_id'))) { $operations = $o_engine->operationsOf((int)$instance->getPrimaryKey()); }
			} elseif ($table === 'ca_collections') {
				if ($o_engine->isOperationType((int)$instance->get('type_id'))) { $operations = [(int)$instance->getPrimaryKey()]; }
			}
			if (sizeof($operations)) { Archeologie::flag($operations); $this->afterResponse(); }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'archeologie: '.$e->getMessage(), 'archeologiePlugin::changed');
		}
	}
	# -------------------------------------------------------
	public function hookSaveItem(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	public function hookInsertItem(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	public function hookAfterBundleUpdate(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	# -------------------------------------------------------
	/** Recomputes the flagged operations once the response has been sent, or at the end of a command-line run */
	private function afterResponse() : void {
		$settings = self::settings($this->ops_plugin_path);
		if (self::$s_after_response || (($limit = (int)$settings['dirty_after_save']) <= 0)) { return; }
		self::$s_after_response = true;
		$path = $this->ops_plugin_path;
		register_shutdown_function(static function() use ($settings, $limit, $path) {
			try {
				if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
				ignore_user_abort(true);
				require_once($path.'/lib/Archeologie.php');
				(new Archeologie($settings))->runDirty($limit);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'archeologie: '.$e->getMessage(), 'archeologiePlugin::afterResponse');
			} finally {
				self::$s_after_response = false;
			}
		});
	}
	# -------------------------------------------------------
	/** Background task: flagged operations, check of the numbers of containers, and the full pass once a day */
	public function hookPeriodicTask(&$pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled']) { return true; }
		try {
			require_once($this->ops_plugin_path.'/lib/Archeologie.php');
			if (!Archeologie::occupation()) { return true; }
			if (!Archeologie::installed()) { Archeologie::install(); }
			$o_engine = new Archeologie($settings);
			$last = $o_engine->lastFullRun();
			if (!$last || ((date('Y-m-d', $last) !== date('Y-m-d')) && ((int)date('G') >= $settings['full_run_hour']))) {
				$o_engine->runAll();
			} else {
				if ($settings['check_each_run']) { $o_engine->check(); }
				$o_engine->runDirty($settings['dirty_per_run']);
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'archeologie: '.$e->getMessage(), 'archeologiePlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	/** Left column of an operation: its volume. Added to what other plugins put there. */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || ($t_item->tableName() !== 'ca_collections') || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_view_archeologie')) { return $pa_params; }
		try {
			require_once($this->ops_plugin_path.'/lib/Archeologie.php');
			$o_engine = new Archeologie($settings);
			if (!$o_engine->isOperationType((int)$t_item->get('type_id'))) { return $pa_params; }
			require_once($this->ops_plugin_path.'/lib/ArcheologieView.php');
			$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').ArcheologieView::inspector($o_request, $o_engine, $id);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'archeologie: '.$e->getMessage(), 'archeologiePlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_view_archeologie')) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$pa_menu_bar['idc_tools']['navigation']['archeologie'] = [
			'displayName' => IdC::_t('Archaeological operations'),
			'default' => ['module' => 'archeologie', 'controller' => 'Operations', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_view_archeologie' => ['label' => IdC::_t('Can see the volume of the archaeological operations'), 'description' => IdC::_t('User can see the list of the operations and the volume of their containers.')],
			'can_recompute_archeologie' => ['label' => IdC::_t('Can recompute the volume of the operations'), 'description' => IdC::_t('User can start the full computation of the volumes on demand.')]
		];
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['archeologieInfo'] = [
			'domain' => ['module' => 'archeologie', 'controller' => 'Operations'],
			'handler' => ['module' => 'archeologie', 'controller' => 'Operations', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
}
