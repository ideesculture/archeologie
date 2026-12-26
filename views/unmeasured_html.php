<?php
/** Containers of an operation without measure */
$e = fn($text) => ArcheologieView::e($text);
$operation = $this->getVar('operation');
$rows = $this->getVar('rows');
print ArcheologieView::style();
?>
<div class="arPage">
	<div class="arMuted"><a href="<?= $e(caNavUrl($this->request, 'archeologie', 'Operations', 'Index')); ?>">&larr; <?= $e(IdC::_t('Archaeological operations')); ?></a></div>
	<h1><?= $e(IdC::_t('Containers without measure')); ?></h1>
	<p><a href="<?= $e(caEditorUrl($this->request, 'ca_collections', (int)$operation->getPrimaryKey())); ?>"><?= $e($operation->get('ca_collections.idno')); ?></a> — <?= $e($operation->getLabelForDisplay()); ?>. <?= $e(IdC::_t('Height, width and depth are needed to count a container.')); ?></p>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('None.')); ?></p>
<?php } else { ?>
	<table>
		<tr><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th></tr>
<?php foreach ($rows as $row) { ?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$row['object_id'])); ?>"><?= $e($row['idno']); ?></a></td><td><?= $e($row['name']); ?></td></tr>
<?php } ?>
	</table>
<?php } ?>
</div>
