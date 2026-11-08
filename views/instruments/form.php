<?php
/** @var array<string, mixed>|null $instrument */
/** @var array<int, array<string, mixed>> $members */
$editing = $instrument !== null;
?>
<div class="d-flex justify-content-between align-items-center mb-4"><h2 class="h3 fw-bold"><?= e(__($editing ? 'instruments_edit' : 'instruments_create')) ?></h2><a href="/instruments" class="btn btn-outline-secondary"><?= e(__('back')) ?></a></div>
<div class="card shadow-sm border-0"><div class="card-body">
<form method="POST" action="<?= $editing ? '/instruments/' . (int) $instrument['id'] . '/update' : '/instruments' ?>">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label" for="name"><?= e(__('instrument_name')) ?> *</label><input class="form-control" id="name" name="name" required maxlength="100" value="<?= e($instrument['name'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="serial_number"><?= e(__('instrument_serial_number')) ?></label><input class="form-control" id="serial_number" name="serial_number" maxlength="100" value="<?= e($instrument['serial_number'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="manufacture_year"><?= e(__('instrument_year')) ?></label><input class="form-control" id="manufacture_year" name="manufacture_year" type="number" min="1" max="9999" value="<?= e((string) ($instrument['manufacture_year'] ?? '')) ?>"></div>
    <div class="mb-3"><label class="form-label" for="condition"><?= e(__('instrument_condition')) ?></label><textarea class="form-control" id="condition" name="condition"><?= e($instrument['condition'] ?? '') ?></textarea></div>
    <div class="mb-3"><label class="form-label" for="ownership_type"><?= e(__('instrument_ownership_type')) ?></label><select class="form-select" id="ownership_type" name="ownership_type"><option value="club" <?= ($instrument['ownership_type'] ?? 'club') === 'club' ? 'selected' : '' ?>><?= e(__('instrument_ownership_club')) ?></option><option value="loan" <?= ($instrument['ownership_type'] ?? '') === 'loan' ? 'selected' : '' ?>><?= e(__('instrument_ownership_loan')) ?></option></select></div>
    <div class="mb-3"><label class="form-label" for="member_id"><?= e(__('instrument_member')) ?></label><select class="form-select" id="member_id" name="member_id"><option value="">—</option><?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (string) ($instrument['member_id'] ?? '') === (string) $member['id'] ? 'selected' : '' ?>><?= e(trim($member['first_name'] . ' ' . $member['last_name'])) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit"><?= e(__('save')) ?></button>
</form></div></div>