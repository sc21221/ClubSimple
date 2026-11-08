<?php
/** @var string $search */
/** @var array<int, array<string, mixed>> $instruments */
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div><h2 class="h3 fw-bold mb-1"><?= e(__('instruments_title')) ?></h2><p class="text-muted mb-0"><?= e(__('instruments_subtitle')) ?></p></div>
    <a class="btn btn-primary" href="/instruments/create"><?= e(__('instruments_create')) ?></a>
</div>
<form method="GET" action="/instruments" class="d-flex gap-2 mb-3">
    <input class="form-control" type="search" name="search" value="<?= e($search) ?>" aria-label="<?= e(__('instruments_filter_search')) ?>" placeholder="<?= e(__('instruments_filter_search')) ?>">
    <button class="btn btn-outline-primary" type="submit"><?= e(__('search')) ?></button>
</form>
<div class="card shadow-sm border-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(__('instrument_name')) ?></th><th><?= e(__('instrument_serial_number')) ?></th><th><?= e(__('instrument_ownership_type')) ?></th><th><?= e(__('instrument_member')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($instruments as $instrument): ?>
        <tr><td><a href="/instruments/<?= (int) $instrument['id'] ?>"><?= e($instrument['name']) ?></a></td><td><?= e($instrument['serial_number'] ?? '') ?></td><td><?= e(__($instrument['ownership_type'] === 'club' ? 'instrument_ownership_club' : 'instrument_ownership_loan')) ?></td><td><?= e($instrument['member_name'] ?? '') ?></td><td><a class="btn btn-outline-secondary btn-sm" href="/instruments/<?= (int) $instrument['id'] ?>/edit"><?= e(__('edit')) ?></a></td></tr>
    <?php endforeach; ?>
    <?php if (!$instruments): ?><tr><td colspan="5" class="text-center text-muted py-4"><?= e(__('instruments_none_found')) ?></td></tr><?php endif; ?>
    </tbody>
</table></div></div>