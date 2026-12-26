<?php
/**
 * Volume of the archaeological operations.
 *
 * The volume of an operation is the sum of the measures of the containers related to it, by the
 * rules of the "occupation" plugin (a measured container counts for itself, a container without
 * height counts for the containers directly inside it, containers without measure are reported
 * apart). It is kept in a table of the plugin and computed in the background: the record of the
 * operation is never saved by the computation.
 */
class Archeologie {
	# -------------------------------------------------------
	const VOLUMES = 'plugin_archeologie_volumes';
	const DIRTY = 'plugin_archeologie_dirty';
	const UNMEASURED = 'plugin_archeologie_unmeasured';
	/** @var array */
	private $settings;
	/** @var Db */
	private $db;
	/** @var bool|null */
	private static $installed = null;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	public static function installed() : bool {
		if (self::$installed === null) {
			$qr = (new Db())->query("SHOW TABLES LIKE '".self::VOLUMES."'");
			self::$installed = (bool)$qr->nextRow();
		}
		return self::$installed;
	}
	# -------------------------------------------------------
	public static function install() : bool {
		$o_db = new Db();
		// collection_id 0 of the volumes table keeps the time of the last full pass
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::VOLUMES." (
			collection_id INT UNSIGNED NOT NULL PRIMARY KEY, m3 DOUBLE NOT NULL DEFAULT 0,
			containers INT UNSIGNED NOT NULL DEFAULT 0, computed_at INT UNSIGNED NOT NULL DEFAULT 0
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::DIRTY." (collection_id INT UNSIGNED NOT NULL PRIMARY KEY, queued_at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::UNMEASURED." (collection_id INT UNSIGNED NOT NULL, object_id INT UNSIGNED NOT NULL, PRIMARY KEY (collection_id, object_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		return self::$installed = true;
	}
	# -------------------------------------------------------
	/** Engine of the occupation plugin, which holds the rules of measure; null when the plugin is not there */
	public static function occupation() : ?Occupation {
		static $engine = false;
		if ($engine === false) {
			$engine = null;
			$path = __CA_APP_DIR__.'/plugins/occupation';
			if (file_exists($path.'/lib/Occupation.php') && file_exists($path.'/occupationPlugin.php')) {
				require_once($path.'/occupationPlugin.php');
				require_once($path.'/lib/Occupation.php');
				if (method_exists('Occupation', 'measureSet')) { $engine = new Occupation(occupationPlugin::settings($path)); }
			}
		}
		return $engine;
	}
	# -------------------------------------------------------
	/** @return int[] ids of the collection types that are operations */
	public function operationTypeIds() : array {
		static $cache = [];
		$key = join(',', $this->settings['operation_types']);
		if (!isset($cache[$key])) {
			$cache[$key] = [];
			foreach ($this->settings['operation_types'] as $code) { if ($id = (int)caGetListItemID('collection_types', $code)) { $cache[$key][] = $id; } }
		}
		return $cache[$key];
	}
	# -------------------------------------------------------
	public function isOperationType(int $type_id) : bool { return in_array($type_id, $this->operationTypeIds(), true); }
	# -------------------------------------------------------
	public function isOperation(int $collection_id) : bool {
		$qr = $this->db->query("SELECT type_id FROM ca_collections WHERE collection_id = ? AND deleted = 0", [$collection_id]);
		return $qr->nextRow() && $this->isOperationType((int)$qr->get('type_id'));
	}
	# -------------------------------------------------------
	/** SQL condition on the relationship type between a container and its operation, and its parameter */
	private function relationship() : array {
		if (($code = $this->settings['operation_relationship']) === '') { return ['', []]; }
		$qr = $this->db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)Datamodel::getTableNum('ca_objects_x_collections'), $code]);
		return $qr->nextRow() ? [' AND x.type_id = ?', [(int)$qr->get('type_id')]] : [' AND 1 = 0', []];
	}
	# -------------------------------------------------------
	/** @return int[] containers related to an operation */
	public function containersOf(int $collection_id) : array {
		if (!($o_occupation = self::occupation()) || !sizeof($types = $o_occupation->containerTypeIds())) { return []; }
		[$where, $params] = $this->relationship();
		$qr = $this->db->query("
			SELECT DISTINCT o.object_id FROM ca_objects_x_collections x
			INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.type_id IN (?)
			WHERE x.collection_id = ?{$where}
		", array_merge([$types, $collection_id], $params));
		return array_map('intval', $qr->getAllFieldValues('object_id') ?: []);
	}
	# -------------------------------------------------------
	/** @return int[] operations a container is related to */
	public function operationsOf(int $object_id) : array {
		if (!sizeof($types = $this->operationTypeIds())) { return []; }
		[$where, $params] = $this->relationship();
		$qr = $this->db->query("
			SELECT DISTINCT c.collection_id FROM ca_objects_x_collections x
			INNER JOIN ca_collections c ON c.collection_id = x.collection_id AND c.deleted = 0 AND c.type_id IN (?)
			WHERE x.object_id = ?{$where}
		", array_merge([$types, $object_id], $params));
		return array_map('intval', $qr->getAllFieldValues('collection_id') ?: []);
	}
	# -------------------------------------------------------
	/** @return array collection_id => number of containers related to it */
	private function containerCounts() : array {
		if (!($o_occupation = self::occupation()) || !sizeof($types = $o_occupation->containerTypeIds()) || !sizeof($operations = $this->operationTypeIds())) { return []; }
		[$where, $params] = $this->relationship();
		$qr = $this->db->query("
			SELECT x.collection_id, COUNT(DISTINCT o.object_id) c FROM ca_objects_x_collections x
			INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.type_id IN (?)
			INNER JOIN ca_collections c ON c.collection_id = x.collection_id AND c.deleted = 0 AND c.type_id IN (?)
			WHERE 1 = 1{$where} GROUP BY x.collection_id
		", array_merge([$types, $operations], $params));
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('collection_id')] = (int)$qr->get('c'); }
		return $out;
	}
	# -------------------------------------------------------
	# Computation
	# -------------------------------------------------------
	public function compute(int $collection_id) : void {
		if (($collection_id <= 0) || !($o_occupation = self::occupation())) { return; }
		$containers = $this->containersOf($collection_id);
		$measure = $o_occupation->measureSet($containers);
		$this->db->query("REPLACE INTO ".self::VOLUMES." (collection_id, m3, containers, computed_at) VALUES (?, ?, ?, ?)", [$collection_id, $measure['m3'], sizeof($containers), time()]);
		$this->db->query("DELETE FROM ".self::UNMEASURED." WHERE collection_id = ?", [$collection_id]);
		foreach (array_unique($measure['unmeasured']['m3']) as $id) { $this->db->query("INSERT IGNORE INTO ".self::UNMEASURED." (collection_id, object_id) VALUES (?, ?)", [$collection_id, $id]); }
	}
	# -------------------------------------------------------
	/** Flags operations to recompute. Silent on failure: a missing table never prevents a save. */
	public static function flag(array $collection_ids) : void {
		if (!self::installed()) { return; }
		try {
			$o_db = new Db();
			foreach (array_unique(array_filter(array_map('intval', $collection_ids))) as $id) { $o_db->query("INSERT IGNORE INTO ".self::DIRTY." (collection_id, queued_at) VALUES (?, ?)", [$id, time()]); }
		} catch (Throwable $e) {}
	}
	# -------------------------------------------------------
	/** Recomputes the flagged operations, oldest first. @return int operations recomputed */
	public function runDirty(int $limit) : int {
		if (!self::installed()) { return 0; }
		$qr = $this->db->query("SELECT collection_id FROM ".self::DIRTY." ORDER BY queued_at, collection_id LIMIT ".max(1, $limit));
		$done = 0;
		foreach (array_map('intval', $qr->getAllFieldValues('collection_id') ?: []) as $collection_id) {
			$this->db->query("DELETE FROM ".self::DIRTY." WHERE collection_id = ?", [$collection_id]);
			if ($this->isOperation($collection_id)) { $this->compute($collection_id); } else { $this->forget($collection_id); }
			$done++;
		}
		return $done;
	}
	# -------------------------------------------------------
	private function forget(int $collection_id) : void {
		$this->db->query("DELETE FROM ".self::VOLUMES." WHERE collection_id = ?", [$collection_id]);
		$this->db->query("DELETE FROM ".self::UNMEASURED." WHERE collection_id = ?", [$collection_id]);
	}
	# -------------------------------------------------------
	public function dirtyCount() : int {
		$qr = $this->db->query("SELECT COUNT(*) c FROM ".self::DIRTY);
		return $qr->nextRow() ? (int)$qr->get('c') : 0;
	}
	# -------------------------------------------------------
	/** Flags the operations whose number of containers is not the one computed. @return int operations flagged */
	public function check() : int {
		$live = $this->containerCounts();
		$stored = [];
		$qr = $this->db->query("SELECT collection_id, containers FROM ".self::VOLUMES." WHERE collection_id > 0");
		while ($qr->nextRow()) { $stored[(int)$qr->get('collection_id')] = (int)$qr->get('containers'); }
		$differ = [];
		foreach ($live as $id => $count) { if (($stored[$id] ?? 0) !== $count) { $differ[] = $id; } }
		foreach ($stored as $id => $count) { if ($count && !isset($live[$id])) { $differ[] = $id; } }
		self::flag($differ);
		return sizeof($differ);
	}
	# -------------------------------------------------------
	/** Full pass: every operation. @return int operations computed */
	public function runAll() : int {
		$ids = [];
		if (sizeof($types = $this->operationTypeIds())) {
			$qr = $this->db->query("SELECT collection_id FROM ca_collections WHERE deleted = 0 AND type_id IN (?)", [$types]);
			$ids = array_map('intval', $qr->getAllFieldValues('collection_id') ?: []);
		}
		foreach ($ids as $id) { $this->compute($id); }
		$this->db->query("DELETE v FROM ".self::VOLUMES." v LEFT JOIN ca_collections c ON c.collection_id = v.collection_id AND c.deleted = 0 WHERE v.collection_id > 0 AND c.collection_id IS NULL");
		$this->db->query("DELETE u FROM ".self::UNMEASURED." u LEFT JOIN ca_collections c ON c.collection_id = u.collection_id AND c.deleted = 0 WHERE c.collection_id IS NULL");
		$this->db->query("DELETE FROM ".self::DIRTY);
		$this->db->query("REPLACE INTO ".self::VOLUMES." (collection_id, computed_at) VALUES (0, ?)", [time()]);
		return sizeof($ids);
	}
	# -------------------------------------------------------
	public function lastFullRun() : int {
		$qr = $this->db->query("SELECT computed_at FROM ".self::VOLUMES." WHERE collection_id = 0");
		return $qr->nextRow() ? (int)$qr->get('computed_at') : 0;
	}
	# -------------------------------------------------------
	# Reading
	# -------------------------------------------------------
	/** Volume of one operation: [m3, containers, unmeasured, computed_at], or null when it was never computed */
	public function volume(int $collection_id) : ?array {
		if (!self::installed()) { return null; }
		$qr = $this->db->query("SELECT v.*, (SELECT COUNT(*) FROM ".self::UNMEASURED." u WHERE u.collection_id = v.collection_id) unmeasured FROM ".self::VOLUMES." v WHERE v.collection_id = ?", [$collection_id]);
		if (!$qr->nextRow()) { return null; }
		return ['m3' => (float)$qr->get('m3'), 'containers' => (int)$qr->get('containers'), 'unmeasured' => (int)$qr->get('unmeasured'), 'computed_at' => (int)$qr->get('computed_at')];
	}
	# -------------------------------------------------------
	/** Text value of a field of the operations: collection_id => value */
	private function fieldValues(string $element_code, array $ids) : array {
		$out = [];
		if (($element_code === '') || !sizeof($ids) || !($element_id = (int)ca_metadata_elements::getElementID($element_code))) { return $out; }
		$qr = $this->db->query("
			SELECT a.row_id, v.value_longtext1 FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
			WHERE a.table_num = ? AND a.row_id IN (?) ORDER BY a.attribute_id
		", [$element_id, (int)Datamodel::getTableNum('ca_collections'), $ids]);
		while ($qr->nextRow()) { $id = (int)$qr->get('row_id'); if (!isset($out[$id]) && (trim((string)$qr->get('value_longtext1')) !== '')) { $out[$id] = (string)$qr->get('value_longtext1'); } }
		return $out;
	}
	# -------------------------------------------------------
	/** Names of the places related to the operations: collection_id => [name, ...] */
	private function placeNames(array $ids) : array {
		$out = [];
		if (!sizeof($ids)) { return $out; }
		$params = [$ids]; $type_sql = '';
		if (($code = (string)$this->settings['place_relationship']) !== '') {
			$t_rel_type = new ca_relationship_types();
			if (!($type_id = (int)$t_rel_type->getRelationshipTypeID('ca_places_x_collections', $code))) { return $out; }
			$type_sql = ' AND x.type_id = ?'; $params[] = $type_id;
		}
		$qr = $this->db->query("
			SELECT x.collection_id, p.place_id, MIN(l.name) name FROM ca_places_x_collections x
			INNER JOIN ca_places p ON p.place_id = x.place_id AND p.deleted = 0
			LEFT JOIN ca_place_labels l ON l.place_id = p.place_id AND l.is_preferred = 1
			WHERE x.collection_id IN (?)".$type_sql." GROUP BY x.collection_id, p.place_id ORDER BY x.relation_id
		", $params);
		while ($qr->nextRow()) { if (($name = trim((string)$qr->get('name'))) !== '') { $out[(int)$qr->get('collection_id')][] = $name; } }
		return $out;
	}
	# -------------------------------------------------------
	/** Every operation with its volume, by code: [[collection_id, idno, name, commune, year, m3, containers, unmeasured, computed_at], ...] */
	public function operations() : array {
		if (!sizeof($types = $this->operationTypeIds())) { return []; }
		$installed = self::installed();
		$qr = $this->db->query("
			SELECT c.collection_id, c.idno, MIN(l.name) name".($installed ? ", v.m3, v.containers, v.computed_at, (SELECT COUNT(*) FROM ".self::UNMEASURED." u WHERE u.collection_id = c.collection_id) unmeasured" : "")."
			FROM ca_collections c
			LEFT JOIN ca_collection_labels l ON l.collection_id = c.collection_id AND l.is_preferred = 1
			".($installed ? "LEFT JOIN ".self::VOLUMES." v ON v.collection_id = c.collection_id" : "")."
			WHERE c.deleted = 0 AND c.type_id IN (?) GROUP BY c.collection_id ORDER BY c.idno
		", [$types]);
		$rows = [];
		while ($qr->nextRow()) {
			$rows[(int)$qr->get('collection_id')] = ['collection_id' => (int)$qr->get('collection_id'), 'idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name'),
				'm3' => $installed && ($qr->get('computed_at') !== null) ? (float)$qr->get('m3') : null, 'containers' => $installed ? (int)$qr->get('containers') : 0,
				'unmeasured' => $installed ? (int)$qr->get('unmeasured') : 0, 'computed_at' => $installed ? (int)$qr->get('computed_at') : 0, 'commune' => '', 'year' => ''];
		}
		foreach ($this->fieldValues($this->settings['year_element'], array_keys($rows)) as $id => $value) { $rows[$id]['year'] = $value; }
		if (!empty($this->settings['place_column'])) { foreach ($this->placeNames(array_keys($rows)) as $id => $names) { $rows[$id]['commune'] = join(', ', $names); } }
		return array_values($rows);
	}
	# -------------------------------------------------------
	/** Containers of an operation without measure: [[object_id, idno, name], ...] */
	public function unmeasured(int $collection_id, int $limit=500) : array {
		if (!self::installed()) { return []; }
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, MIN(l.name) name FROM ".self::UNMEASURED." u
			INNER JOIN ca_objects o ON o.object_id = u.object_id AND o.deleted = 0
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE u.collection_id = ? GROUP BY o.object_id ORDER BY o.idno LIMIT ".max(1, $limit)
		, [$collection_id]);
		$out = [];
		while ($qr->nextRow()) { $out[] = ['object_id' => (int)$qr->get('object_id'), 'idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name')]; }
		return $out;
	}
	# -------------------------------------------------------
	/** "1,96 m³": three decimals at most below one cubic metre, two above */
	public static function cubicMetres(float $value) : string {
		$s = number_format($value, ((abs($value) < 1) && ($value != 0)) ? 3 : 2, ',', ' ');
		return ((strpos($s, ',') !== false) ? rtrim(rtrim($s, '0'), ',') : $s).' m³';
	}
	# -------------------------------------------------------
}
