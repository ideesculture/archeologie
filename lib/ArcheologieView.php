<?php
/** Display fragments of the archeologie plugin */
class ArcheologieView {
	# -------------------------------------------------------
	public static function e($text) : string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
	# -------------------------------------------------------
	public static function style() : string {
		return "<style>
			.arPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
			.arPage h1 { font-size: 20px; margin: 4px 0 8px 0; }
			.arMuted { color: #555; }
			.arScroll { overflow-x: auto; }
			.arPage table { border-collapse: collapse; width: 100%; margin: 10px 0 14px 0; }
			.arPage th, .arPage td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
			.arPage th { background: #f2f2f2; }
			.arPage td.arNumber, .arPage th.arNumber { text-align: right; white-space: nowrap; }
			.arPage tfoot td { font-weight: 700; border-top: 2px solid #999; }
			.arButton { display: inline-block; padding: 7px 14px; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; font-size: 13px; cursor: pointer; text-decoration: none; }
			/* a button written as a link keeps its white text whatever the colour the theme gives to links */
			.arPage a.arButton, .arPage a.arButton:link, .arPage a.arButton:visited { color: #fff; }
			.arButton:hover, .arButton:focus { background: #14545d; color: #fff; }
			.arMessage { padding: 8px 10px; margin: 10px 0; border: 1px solid #ccc; border-left: 4px solid #a15c00; background: #fff6e0; }
			@media screen and (max-width: 640px) { .arNarrowHide { display: none; } }
		</style>";
	}
	# -------------------------------------------------------
	/** Line of the left column of an operation */
	public static function inspector($request, Archeologie $engine, int $collection_id) : string {
		$e = fn($s) => self::e($s);
		$s = "<div class='archeologie' style='margin:8px 0;padding:8px;border-top:1px solid #ddd;font-size:12px;line-height:1.5;'>"
			."<div style='display:flex;justify-content:space-between;align-items:center;gap:8px;'><strong>".$e(IdC::_t('Volume of the operation'))."</strong>"
			."<a href='".$e(caNavUrl($request, 'archeologie', 'Operations', 'Index'))."' style='padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$e(IdC::_t('List'))."</a></div>";
		if (!Archeologie::occupation()) {
			$s .= "<div style='color:#555;'>".$e(IdC::_t('The occupation plugin, which holds the rules of measure, is not installed.'))."</div>";
		} elseif (!($volume = $engine->volume($collection_id))) {
			$s .= "<div style='color:#555;'>".$e(IdC::_t('not computed yet'))."</div>";
		} else {
			$s .= "<div><span style='font-size:16px;font-weight:700;'>".$e(Archeologie::cubicMetres($volume['m3']))."</span> · ".$e(IdC::_t('%1 container(s)', $volume['containers']))."</div>";
			if ($volume['unmeasured'] > 0) { $s .= "<div><a href='".$e(caNavUrl($request, 'archeologie', 'Operations', 'Unmeasured', ['id' => $collection_id]))."'>".$e(IdC::_t('plus %1 container(s) without measure', $volume['unmeasured']))."</a></div>"; }
			$s .= "<div style='color:#555;font-size:11px;'>".$e(IdC::_t('computed on %1', date('d/m/Y H:i', $volume['computed_at'])))."</div>";
		}
		return $s."</div>";
	}
	# -------------------------------------------------------
}
