<?php
/** The operations with the volume of their containers */
$e = fn($text) => ArcheologieView::e($text);
$rows = $this->getVar('rows');
$settings = $this->getVar('settings');
$last = (int)$this->getVar('last_full_run');
$commune = ($settings['commune_element'] !== ''); $year = ($settings['year_element'] !== '');
print ArcheologieView::style();
?>
<div class="arPage">
	<h1><?= $e(IdC::_t('Archaeological operations')); ?></h1>
	<p class="arMuted"><?= $e(IdC::_t('Total volume of the containers related to each operation. A measured container counts for itself; a container without height counts for the containers directly inside it.')); ?></p>
<?php if (!$this->getVar('has_occupation')) { ?>
	<div class="arMessage" role="alert"><?= $e(IdC::_t('The occupation plugin, which holds the rules of measure, is not installed.')); ?></div>
<?php } ?>
	<p class="arMuted"><?= $e($last ? IdC::_t('Last full computation: %1.', date('d/m/Y H:i', $last)) : IdC::_t('The full computation has not run yet.')); ?>
		<?= ((int)$this->getVar('waiting') > 0) ? $e(IdC::_t('%1 operation(s) are being recomputed.', (int)$this->getVar('waiting'))) : ''; ?></p>
<?php if (($new_type = (string)$this->getVar('new_type')) !== '') { ?>
	<p><a class="arButton" href="<?= $e(caNavUrl($this->request, 'editor/collections', 'CollectionEditor', 'Edit', ['type_id' => $new_type])); ?>"><?= $e(IdC::_t('New operation')); ?></a></p>
<?php } ?>
<?php if ($this->getVar('can_recompute')) { ?>
	<?= caFormTag($this->request, 'Recompute', 'arRecompute', 'archeologie/Operations', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<button type="submit" class="arButton"><?= $e(IdC::_t('Recompute everything now')); ?></button>
	</form>
<?php } ?>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('No operation.')); ?></p>
<?php } else { $total = 0.0; $containers = 0; ?>
	<div class="arScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Code')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><?php if ($commune) { ?><th class="arNarrowHide"><?= $e(IdC::_t('Municipality')); ?></th><?php } ?><?php if ($year) { ?><th class="arNarrowHide"><?= $e(IdC::_t('Year')); ?></th><?php } ?>
			<th class="arNumber"><?= $e(IdC::_t('Volume')); ?></th><th class="arNumber"><?= $e(IdC::_t('Containers')); ?></th><th><?= $e(IdC::_t('Without measure')); ?></th></tr></thead>
		<tbody>
<?php foreach ($rows as $row) { $total += (float)$row['m3']; $containers += $row['containers']; ?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_collections', (int)$row['collection_id'])); ?>"><?= $e($row['idno']); ?></a></td><td><?= $e($row['name']); ?></td>
			<?php if ($commune) { ?><td class="arNarrowHide"><?= $e($row['commune']); ?></td><?php } ?><?php if ($year) { ?><td class="arNarrowHide"><?= $e($row['year']); ?></td><?php } ?>
			<td class="arNumber"><?= ($row['m3'] === null) ? "<span class='arMuted'>".$e(IdC::_t('not computed yet'))."</span>" : $e(Archeologie::cubicMetres($row['m3'])); ?></td>
			<td class="arNumber"><?= (int)$row['containers']; ?></td>
			<td><?= ($row['unmeasured'] > 0) ? "<a href='".$e(caNavUrl($this->request, 'archeologie', 'Operations', 'Unmeasured', ['id' => (int)$row['collection_id']]))."'>".$e(IdC::_t('%1 container(s)', (int)$row['unmeasured']))."</a>" : ''; ?></td></tr>
<?php } ?>
		</tbody>
		<tfoot><tr><td colspan="<?= 2 + ($commune ? 1 : 0) + ($year ? 1 : 0); ?>"><?= $e(IdC::_t('Total of the %1 operation(s)', sizeof($rows))); ?></td><td class="arNumber"><?= $e(Archeologie::cubicMetres($total)); ?></td><td class="arNumber"><?= (int)$containers; ?></td><td></td></tr></tfoot>
	</table></div>
<?php } ?>
</div>
