<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(['superadmin']);
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if (!personal_accounts_mode() && $action === 'reveal_apify') {
        json_out(['ok'=>true, 'token'=>(string)(social_config()['token'] ?? '')]);
    }
    if ($action !== 'save' && $action !== 'test') {
        http_response_code(422);
        exit('Unknown settings action.');
    }
    try {
        if ($action === 'save') {
            apify_save_token($_POST['apify_token'] ?? null);
            flash('Apify token saved.');
        } else {
            apify_test_saved_token();
            flash('Apify accepted the saved token.');
        }
    } catch (InvalidArgumentException | RuntimeException $error) {
        flash($error->getMessage(), 'err');
    }
    redirect('social-setup.php');
}

$command = 'php ' . dirname(__FILE__) . '/scripts/sync-social.php';
$last = q("SELECT v FROM meta WHERE k='social_cron_last_run'")->fetchColumn();
$configured = social_enabled();
page_header('Settings', 'settings');
?>
<div class="personal">
  <header class="personal-heading">
    <div><h1>Settings</h1><p>Manage the connection that collects audience stats and published content.</p></div>
  </header>

  <div class="personal-settings">
    <section class="panel settings-panel" aria-labelledby="apify-heading">
      <div class="settings-panel-heading">
        <div><h2 id="apify-heading"><?= icon('key') ?> Apify connection</h2><p>One Apify token powers all linked profiles.</p></div>
        <span class="social-status"><?= $configured ? 'Token configured' : 'Setup required' ?></span>
      </div>
      <form method="post" class="form" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <label>Apify API token
          <input type="password" name="apify_token" autocomplete="new-password" spellcheck="false" placeholder="apify_api_…" minlength="16" maxlength="512" required>
        </label>
        <p class="hint">Create a token under <a href="https://console.apify.com/account/integrations" target="_blank" rel="noopener noreferrer">Apify Console → Integrations</a>. <?= $configured ? 'Saving a new token replaces the active credential.' : 'The saved token stays on the server.' ?></p>
        <div><button class="btn primary" type="submit">Save token</button></div>
      </form>
      <form method="post" class="settings-test">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test">
        <button class="btn" type="submit" <?= $configured ? '' : 'disabled' ?>>Test saved connection</button>
        <p class="hint">Checks whether Apify accepts the token and leaves sync jobs untouched.</p>
      </form>
    </section>

    <section class="panel settings-panel" aria-labelledby="scheduler-heading">
      <div class="settings-panel-heading">
        <div><h2 id="scheduler-heading"><?= icon('clock') ?> Background sync</h2><p>Collect stats when nobody has the dashboard open.</p></div>
      </div>
      <p>In Hostinger hPanel, open <strong>Cron Jobs</strong> and add a custom job for every five minutes.</p>
      <pre class="social-code" id="social-command"><?= e($command) ?></pre>
      <div class="settings-scheduler"><button type="button" class="btn sm" data-copy="#social-command">Copy command</button><span class="hint">Last scheduler run <strong><?= $last ? e($last) : 'Not yet' ?></strong></span></div>
      <p class="hint">Eligible profiles refresh every <?= social_interval() / 3600 ?> hours. Apify charges for sync runs according to your plan and the actors used.</p>
    </section>
  </div>
</div>
<?php page_footer(); ?>
