<?php
require __DIR__ . '/_init.php';
$auth->require('settings.view');
$tabs = ['company' => 'Company', 'billing' => 'Billing & Tax', 'email' => 'Email', 'system' => 'System'];
$tab = isset($tabs[query_string('tab')]) ? query_string('tab') : 'company';
$errors = [];
$val = fn(string $k, string $d = '') => is_post() ? post($k) : setting($db, $k, $d);
$logoOk = fn(string $f) => (bool) preg_match('/^logo-[a-f0-9]+\.(png|jpe?g)$/', $f);

if (is_post()) {
    $auth->require('settings.edit');
    csrf_verify();
    $tab = isset($tabs[post('section')]) ? post('section') : 'company';
    $save = [];
    $len = function (string $k, string $label, int $max, bool $required = false) use (&$errors, &$save) {
        $v = post($k);
        if (($required && $v === '') || mb_strlen($v) > $max) $errors[$k] = $label . ($required ? ' is required' : '') . " (max $max characters).";
        $save[$k] = $v;
    };
    $email = function (string $k) use (&$errors, &$save) {
        $v = post($k);
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $errors[$k] = 'Enter a valid email.';
        $save[$k] = $v;
    };
    if ($tab === 'company') {
        $len('company_name', 'Company name', 100, true); $len('company_address', 'Address', 500); $len('company_phone', 'Phone', 30); $len('company_gst', 'GST / Tax number', 30);
        $email('company_email');
        $w = post('company_website');
        if ($w !== '' && !preg_match('#^https?://#i', $w)) $w = 'https://' . $w;
        if ($w !== '' && (!filter_var($w, FILTER_VALIDATE_URL) || strlen($w) > 200)) $errors['company_website'] = 'Enter a valid website.';
        $save['company_website'] = $w;
        $old = setting($db, 'company_logo');
        $file = $_FILES['logo'] ?? null;
        if ($file && $file['error'] === UPLOAD_ERR_OK) {
            $info = is_uploaded_file($file['tmp_name']) ? @getimagesize($file['tmp_name']) : false;
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg'][$info['mime'] ?? ''] ?? null;
            if ($file['size'] > 1024 * 1024 || !$ext || $info[0] > 4000 || $info[1] > 4000) $errors['logo'] = 'Upload a PNG or JPG logo up to 1 MB (4000 px maximum).';
            else $newLogo = 'logo-' . bin2hex(random_bytes(8)) . '.' . $ext;
        } elseif ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) $errors['logo'] = 'The logo could not be uploaded.';
        if (!$errors) {
            if (isset($newLogo)) { move_uploaded_file($file['tmp_name'], ROOT . '/assets/uploads/' . $newLogo); $save['company_logo'] = $newLogo; }
            elseif (post('remove_logo') === '1') $save['company_logo'] = '';
            if (isset($save['company_logo']) && $logoOk($old)) @unlink(ROOT . '/assets/uploads/' . $old);
        }
    } elseif ($tab === 'billing') {
        $cur = post('currency_symbol');
        if ($cur === '' || mb_strlen($cur) > 5) $errors['currency_symbol'] = 'Enter a currency symbol (1 to 5 characters).';
        $save['currency_symbol'] = $cur;
        $t = post('default_tax_percent');
        if (!is_numeric($t) || $t < 0 || $t > 100) $errors['default_tax_percent'] = 'Tax must be between 0 and 100.';
        $save['default_tax_percent'] = $t;
        $d = post('payment_terms_days');
        if (!ctype_digit($d) || (int) $d > 365) $errors['payment_terms_days'] = 'Enter 0 to 365 days.';
        $save['payment_terms_days'] = $d;
        $len('default_terms', 'Terms', 5000); $len('default_invoice_notes', 'Notes', 2000);
    } elseif ($tab === 'email') {
        $len('mail_from_name', 'Sender name', 80); $email('mail_from_email'); $email('mail_reply_to');
        if (preg_match('/[\r\n<>]/', $save['mail_from_name'])) $errors['mail_from_name'] = 'Remove special characters.';
    } else {
        $tz = post('timezone');
        if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) $errors['timezone'] = 'Choose a time zone.';
        $save['timezone'] = $tz;
        $m = post('session_idle_minutes');
        if (!ctype_digit($m) || (int) $m < 5 || (int) $m > 480) $errors['session_idle_minutes'] = 'Enter 5 to 480 minutes.';
        $save['session_idle_minutes'] = $m;
    }
    if (!$errors) {
        foreach ($save as $k => $v) save_setting($db, $k, $v);
        log_activity($db, $auth->id(), 'settings_save', 'Updated ' . $tabs[$tab] . ' settings');
        flash('success', 'Settings saved.');
        redirect('modules/settings/index.php?tab=' . $tab);
    }
}
$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$field = function (string $k, string $label, string $type = 'text', string $default = '', string $col = 'col-md-6') use ($val, $err, $errors) {
    echo '<div class="' . $col . '"><label class="form-label" for="' . $k . '">' . $label . '</label>';
    if ($type === 'textarea') echo '<textarea class="form-control' . (isset($errors[$k]) ? ' is-invalid' : '') . '" id="' . $k . '" name="' . $k . '" rows="4">' . e($val($k, $default)) . '</textarea>';
    else echo '<input class="form-control' . (isset($errors[$k]) ? ' is-invalid' : '') . '" id="' . $k . '" name="' . $k . '" type="' . $type . '" value="' . e($val($k, $default)) . '"' . ($type === 'number' ? ' step="0.01" min="0"' : '') . '>';
    echo $err($k) . '</div>';
};
$canEdit = $auth->can('settings.edit');
$logo = setting($db, 'company_logo');

$pageTitle = 'Settings';
require ROOT . '/includes/header.php'; ?>
<div class="row g-3">
  <div class="col-lg-8">
    <ul class="nav nav-pills gap-1 mb-3"><?php foreach ($tabs as $k => $l): ?><li class="nav-item-tab"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?></ul>
    <form method="post" enctype="multipart/form-data" class="panel" novalidate><?= csrf_field() ?><input type="hidden" name="section" value="<?= $tab ?>">
      <fieldset <?= $canEdit ? '' : 'disabled' ?>><div class="row g-3 mb-3">
      <?php if ($tab === 'company'):
          $field('company_name', 'Company name'); $field('company_email', 'Email', 'email'); $field('company_phone', 'Phone'); $field('company_website', 'Website'); $field('company_gst', 'GST / Tax number');
          $field('company_address', 'Address', 'textarea', '', 'col-12'); ?>
        <div class="col-12"><label class="form-label" for="logo">Company logo (PNG or JPG, max 1 MB)</label>
          <?php if ($logoOk($logo)): ?><div class="mb-2"><img src="<?= url('assets/uploads/' . $logo) ?>" alt="Logo" style="max-height:60px;max-width:220px"> <label class="ms-3"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label></div><?php endif; ?>
          <input class="form-control<?= isset($errors['logo']) ? ' is-invalid' : '' ?>" type="file" id="logo" name="logo" accept=".png,.jpg,.jpeg"><?= $err('logo') ?></div>
      <?php elseif ($tab === 'billing'):
          $field('currency_symbol', 'Currency symbol', 'text', '₹'); $field('default_tax_percent', 'Default tax %', 'number', '18'); $field('payment_terms_days', 'Default payment terms (days)', 'number', '15');
          $field('default_terms', 'Default quotation terms & conditions', 'textarea', '', 'col-12'); $field('default_invoice_notes', 'Default invoice notes', 'textarea', '', 'col-12'); ?>
      <?php elseif ($tab === 'email'):
          $field('mail_from_name', 'Sender name'); $field('mail_from_email', 'Sender email', 'email'); $field('mail_reply_to', 'Reply-to email', 'email'); ?>
        <div class="col-12"><p class="text-secondary small mb-0">Used for password-reset emails. Mail is sent with the server's PHP mail() function; make sure your hosting allows it.</p></div>
      <?php else: ?>
        <div class="col-md-6"><label class="form-label" for="timezone">Time zone</label><select class="form-select<?= isset($errors['timezone']) ? ' is-invalid' : '' ?>" id="timezone" name="timezone">
          <?php foreach (DateTimeZone::listIdentifiers() as $z): ?><option <?= $val('timezone', 'Asia/Kolkata') === $z ? 'selected' : '' ?>><?= e($z) ?></option><?php endforeach; ?></select><?= $err('timezone') ?></div>
        <?php $field('session_idle_minutes', 'Sign out after inactivity (minutes)', 'number', '30'); ?>
      <?php endif; ?>
      </div></fieldset>
      <?php if ($canEdit): ?><button class="btn btn-primary">Save settings</button><?php endif; ?>
    </form>
  </div>
  <div class="col-lg-4"><section class="panel"><h2>Master data</h2>
    <?php foreach ([['Lead sources', 'modules/settings/sources.php', 'signpost-split', 'settings.view'], ['Services', 'modules/settings/services.php', 'briefcase', 'settings.view'],
                    ['Lead statuses', 'modules/leads/statuses.php', 'tags', 'settings.edit'], ['Roles & permissions', 'admin/roles.php', 'shield-lock', 'roles.view'],
                    ['Login activity', 'admin/login_logs.php', 'clock-history', 'logs.view']] as [$l, $p, $i, $perm]): if (!$auth->can($perm)) continue; ?>
      <a class="list-row text-decoration-none" href="<?= url($p) ?>"><span><i class="bi bi-<?= $i ?> me-2"></i><?= $l ?></span><i class="bi bi-chevron-right"></i></a>
    <?php endforeach; ?></section></div>
</div>
<?php require ROOT . '/includes/footer.php';
