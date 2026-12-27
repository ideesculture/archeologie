<?php
/**
 * Index (GET)        the operations with the volume of their containers
 * Unmeasured (GET)   containers of an operation without measure
 * Recompute (POST)   full computation on demand
 */
require_once(__CA_APP_DIR__.'/plugins/archeologie/lib/Archeologie.php');
require_once(__CA_APP_DIR__.'/plugins/archeologie/lib/ArcheologieView.php');

class OperationsController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only
	const POST_ONLY_ACTIONS = ['Recompute'];
	/** @var array */
	protected $settings;
	/** @var Archeologie */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/archeologie';
		$this->settings = archeologiePlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('archeologie is not enabled'), 404); }
		archeologiePlugin::loadTranslations($plugin_path);
		if (!Archeologie::installed()) { Archeologie::install(); }
		$this->engine = new Archeologie($this->settings);
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed(string $action) : bool {
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction($action)) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	private function notify(string $message, bool $error=false) : void {
		(new NotificationManager($this->request))->addNotification($message, $error ? __NOTIFICATION_TYPE_ERROR__ : __NOTIFICATION_TYPE_INFO__);
	}
	# -------------------------------------------------------
	/** Operation the user may read, or null */
	private function operation(int $id) : ?ca_collections {
		$t_collection = new ca_collections($id);
		if (!$id || !$t_collection->getPrimaryKey() || $t_collection->get('deleted') || !$this->engine->isOperationType((int)$t_collection->get('type_id')) || !$t_collection->isReadable($this->request)) { return null; }
		return $t_collection;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed('can_view_archeologie')) { return; }
		$rows = [];
		// an operation the user may not read is left out
		foreach ($this->engine->operations() as $row) { if ($this->operation($row['collection_id'])) { $rows[] = $row; } }
		$this->view->setVar('rows', $rows);
		$this->view->setVar('settings', $this->settings);
		$this->view->setVar('has_occupation', (bool)Archeologie::occupation());
		$this->view->setVar('last_full_run', $this->engine->lastFullRun());
		$this->view->setVar('waiting', $this->engine->dirtyCount());
		$this->view->setVar('can_recompute', (bool)$this->request->user->canDoAction('can_recompute_archeologie'));
		// creation of an operation: the menu "New" of an installation may not list this type
		$this->view->setVar('new_type', $this->request->user->canDoAction('can_create_ca_collections') ? (string)($this->settings['operation_types'][0] ?? '') : '');
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Unmeasured() {
		if (!$this->allowed('can_view_archeologie')) { return; }
		if (!($t_operation = $this->operation((int)$this->request->getParameter('id', pInteger)))) {
			$this->notify(IdC::_t('Unknown operation.'), true);
			$this->response->setRedirect(caNavUrl($this->request, 'archeologie', 'Operations', 'Index'));
			return;
		}
		$rows = [];
		foreach ($this->engine->unmeasured((int)$t_operation->getPrimaryKey()) as $row) {
			$t_object = new ca_objects($row['object_id']);
			if ($t_object->getPrimaryKey() && $t_object->isReadable($this->request)) { $rows[] = $row; }
		}
		$this->view->setVar('operation', $t_operation);
		$this->view->setVar('rows', $rows);
		$this->render('unmeasured_html.php');
	}
	# -------------------------------------------------------
	public function Recompute() {
		if (!$this->allowed('can_recompute_archeologie')) { return; }
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		if (!Archeologie::occupation()) {
			$this->notify(IdC::_t('The occupation plugin, which holds the rules of measure, is not installed.'), true);
		} else {
			$this->notify(IdC::_t('Volume computed for %1 operation(s).', $this->engine->runAll()));
		}
		$this->response->setRedirect(caNavUrl($this->request, 'archeologie', 'Operations', 'Index'));
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
