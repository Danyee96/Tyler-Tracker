<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login();
[$scope, $sp] = creator_scope();

$count = fn(string $where, array $p = []) => (int)q_value("SELECT COUNT(*) FROM creators c WHERE $scope AND $where", array_merge($sp, $p));

$onboarded = $count("c.status = 'onboarded'");
$pending   = $count("c.status = 'invited'");
$signed    = $count("c.contract_status = 'signed'");
$sent      = $count("c.contract_status = 'sent'");
$thisWeek  = $count("c.status = 'onboarded' AND c.onboarded_at >= ?", [date('Y-m-d H:i:s', strtotime('-7 days'))]);

$recent = q("SELECT c.*, m.name AS manager_name FROM creators c LEFT JOIN users m ON m.id = c.manager_id
             WHERE $scope AND c.status = 'onboarded' ORDER BY c.onboarded_at DESC LIMIT 8", $sp)->fetchAll();

$byVertical = q("SELECT COALESCE(c.vertical, 'Not set') AS v, COUNT(*) AS n FROM creators c
                 WHERE $scope AND c.status = 'onboarded' GROUP BY c.vertical ORDER BY n DESC", $sp)->fetchAll();
$maxV = max(array_column($byVertical, 'n') ?: [1]);

admin_header('Creator Onboarding', 'dashboard');
?>
<div class="page-head">
  <div>
    <h1>Creator Onboarding</h1>
  </div>
  <div class="actions">
    <?php if (is_role('owner', 'manager')): ?>
      <a class="btn btn-primary" href="<?= e(base_url('admin/invites.php')) ?>"><?= icon('plus') ?> New invite link</a>
    <?php endif; ?>
    <a class="btn" href="<?= e(base_url('admin/creators.php')) ?>">All creators</a>
  </div>
</div>

<div class="stats">
  <div class="stat glass"><span class="eyebrow">Onboarded</span><strong><?= $onboarded ?></strong><small>+<?= $thisWeek ?> in the last 7 days</small></div>
  <div class="stat glass"><span class="eyebrow">Pending invites</span><strong><?= $pending ?></strong><small>Awaiting submission</small></div>
  <?php if (can_see_group('contract')): ?>
  <div class="stat glass"><span class="eyebrow">Contracts sent</span><strong><?= $sent ?></strong><small>Waiting for signature</small></div>
  <div class="stat glass"><span class="eyebrow">Contracts signed</span><strong><?= $signed ?></strong><small>Completed in the signing portal</small></div>
  <?php endif; ?>
</div>

<div class="grid-2">
  <section class="card glass">
    <h2 class="card-title">Recently onboarded <a class="btn btn-sm" href="<?= e(base_url('admin/creators.php')) ?>">View all</a></h2>
    <?php if (!$recent): ?>
      <div class="empty"><?= icon('inbox') ?><p>No submissions yet. Create an invite or share a form link to get started.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Creator</th><th>Vertical</th><?php if (can_see_group('contract')): ?><th>Contract</th><?php endif; ?><th>Joined</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $c): ?>
            <tr class="clickable" data-href="<?= e(base_url('admin/creator.php?id=' . $c['id'])) ?>">
              <td><div class="who"><span class="avatar"><?= e(initials((string)$c['full_name'])) ?></span><div><strong><?= e($c['full_name'] ?: 'Unnamed') ?></strong><small><?= e($c['discord'] ?: '—') ?></small></div></div></td>
              <td><?= e($c['vertical'] ?: '—') ?></td>
              <?php if (can_see_group('contract')): ?><td><?= contract_badge($c['contract_status']) ?></td><?php endif; ?>
              <td class="muted"><?= e(fmt_date($c['onboarded_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <div>
    <section class="card glass">
      <h2 class="card-title">By vertical</h2>
      <?php if (!$byVertical): ?>
        <p class="muted" style="margin:0">Nothing to show yet.</p>
      <?php else: ?>
        <div style="display:grid;gap:14px">
          <?php foreach ($byVertical as $row): ?>
            <div>
              <div style="display:flex;justify-content:space-between;font-size:13.5px;margin-bottom:6px"><span><?= e($row['v']) ?></span><span class="muted"><?= (int)$row['n'] ?></span></div>
              <div style="height:6px;border-radius:6px;background:rgba(255,255,255,.07);overflow:hidden">
                <div style="height:100%;width:<?= round($row['n'] / $maxV * 100) ?>%;background:linear-gradient(90deg,var(--blue),var(--blue-2));border-radius:6px"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="card glass">
      <h2 class="card-title">Form links <?php if (is_role('owner')): ?><a class="btn btn-sm" href="<?= e(base_url('admin/forms.php')) ?>">Manage</a><?php endif; ?></h2>
      <p class="muted" style="margin:0 0 12px;font-size:13.5px">Share a form link or create a personal invite to prefill creator details.</p>
      <div style="display:grid;gap:12px">
        <?php foreach (all_forms(true) as $fm): ?>
          <div>
            <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px">
              <strong><?= e($fm['name']) ?></strong>
              <?php if ($fm['is_default']): ?><span class="badge badge-blue" style="height:20px;font-size:11px">Default</span><?php endif; ?>
            </div>
            <div class="copy-row">
              <input class="input" id="fl<?= (int)$fm['id'] ?>" readonly value="<?= e(form_link($fm)) ?>">
              <button class="btn btn-sm" type="button" data-copy="fl<?= (int)$fm['id'] ?>"><?= icon('copy') ?></button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</div>
<?php admin_footer();
