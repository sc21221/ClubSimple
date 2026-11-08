<div class="d-flex align-items-center justify-content-between mb-4">
    <h2 class="h3 fw-bold mb-0"><?= __('password_change_title') ?></h2>
    <a href="/dashboard" class="btn btn-outline-secondary"><?= __('back') ?></a>
</div>

<div class="card shadow-sm border-0 col-lg-7 mx-auto">
    <div class="card-body p-4">
        <form action="/account/password" method="POST">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="current_password" class="form-label small fw-semibold"><?= __('password_current') ?></label>
                <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label small fw-semibold"><?= __('password_new') ?></label>
                <input type="password" class="form-control" id="password" name="password" minlength="8" autocomplete="new-password" required>
                <div class="form-text small"><?= __('user_password_min_length') ?></div>
            </div>
            <div class="mb-4">
                <label for="password_confirmation" class="form-label small fw-semibold"><?= __('password_confirm') ?></label>
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="8" autocomplete="new-password" required>
            </div>
            <div class="text-end">
                <a href="/dashboard" class="btn btn-outline-secondary me-2"><?= __('cancel') ?></a>
                <button type="submit" class="btn btn-primary px-4 shadow-sm"><?= __('save') ?></button>
            </div>
        </form>
    </div>
</div>