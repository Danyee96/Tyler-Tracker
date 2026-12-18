<?php
defined('FL') or exit;

function page_header(string $title, string $active = '', bool $bare = false, ?string $navMonth = null): void
{
    global $CONFIG;
    $u = $bare ? null : current_user();
    $app = $CONFIG['app_name'] ?? 'Tyler Hill Creator Tracker';
    if ($app === 'Fluence') $app = 'Tyler Hill Creator Tracker';
    $v = FL_VERSION;
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="theme-color" content="#0b0a09">
<title><?= e($title) ?> · <?= e($app) ?></title>
<link rel="icon" type="image/png" href="assets/tyler-hill-icon.png?v=<?= $v ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
<?php if ($u && personal_accounts_mode()): ?><link rel="stylesheet" href="assets/personal-accounts.css?v=<?= $v ?>"><?php endif; ?>
</head>
<body data-chat-page="<?= basename($_SERVER['SCRIPT_NAME']??'')==='assistant.php'?'1':'0' ?>" data-assistant-user="<?= $u ? (int)$u['id'] : 0 ?>" class="<?= $bare ? 'bare' : ($u ? 'signed-in' . (personal_accounts_mode() ? ' personal-shell' : '') : '') ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php if ($u): ?>
<header class="nav">
  <div class="nav-in">
    <a class="brand" href="index.php"><img class="brand-logo" src="assets/tyler-hill-logo.png?v=<?= $v ?>" alt="<?= e($app) ?>" width="323" height="113"></a>
    <nav class="links" aria-label="Main navigation">
      <?php if (personal_accounts_mode() && is_staff($u)): ?>
        <details class="personal-menu" open>
          <summary><?= icon('trend') ?><span>TH Socials</span></summary>
          <div class="personal-menu-items">
            <a href="<?= e(personal_accounts_link()) ?>" <?= $active === 'personal-overview' ? 'class="on" aria-current="page"' : '' ?>><?= icon('grid') ?><span>Overview</span></a>
            <a href="personal-accounts.php?view=accounts" <?= $active === 'personal-accounts' ? 'class="on" aria-current="page"' : '' ?>><?= icon('users') ?><span>Accounts</span></a>
            <a href="personal-trending.php" <?= $active === 'personal-trending' ? 'class="on" aria-current="page"' : '' ?>><?= icon('pulse') ?><span>Trending</span></a>
          </div>
        </details>
        <?php if ($u['role'] === 'superadmin' || ta_toolkit_has_access($u)): ?>
          <details class="personal-menu toolkit-menu ta-toolkit-brand" <?= str_starts_with($active, 'toolkit-') ? 'open' : '' ?>>
            <summary><img class="module-nav-mark" src="assets/module-brands/ta-toolkit.svg?v=<?= $v ?>" width="22" height="13" alt=""><span>TA Toolkit</span></summary>
            <div class="personal-menu-items" id="ta-live-navigation">
              <?php foreach (TA_TOOLKIT_NAV as $item): ?>
                <?php if (is_string($item)): ?>
                  <?php ta_toolkit_nav_link($item, $active); ?>
                <?php else: [$name, $glyph, $links] = $item; ?>
                  <details class="toolkit-submenu" <?= isset($links[substr($active, strlen('toolkit-'))]) ? 'open' : '' ?>>
                    <summary><?= icon($glyph) ?><span><?= e($name) ?></span></summary>
                    <div class="toolkit-submenu-items">
                      <?php foreach ($links as $key => $label) ta_toolkit_nav_link($key, $active, $label); ?>
                    </div>
                  </details>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
        <?php if ($u['role'] === 'superadmin' || fluence_has_access($u)): ?>
          <details class="personal-menu toolkit-menu fluence-menu fluence-brand" <?= str_starts_with($active, 'fluence-') ? 'open' : '' ?>>
            <summary><?= icon('layers') ?><span>Fluence Tracker</span></summary>
            <div class="personal-menu-items">
              <?php foreach (FLUENCE_NAV as [$name, $glyph, $links]): ?>
                <details class="toolkit-submenu" <?= str_starts_with($active, 'fluence-') && isset($links[substr($active, strlen('fluence-'))]) ? 'open' : '' ?>>
                  <summary><?= icon($glyph) ?><span><?= e($name) ?></span></summary>
                  <div class="toolkit-submenu-items">
                    <?php foreach ($links as $key => $label):
                        $params = [];
                        if (str_starts_with($active, 'fluence-') && in_array($key, FLUENCE_CREATOR_SECTIONS, true)) {
                            $id = filter_var($_GET['creator'] ?? null, FILTER_VALIDATE_INT);
                            $month = is_string($_GET['month'] ?? null) ? valid_month($_GET['month']) : null;
                            if ($id > 0) $params['creator'] = $id;
                            if ($month) $params['month'] = $month;
                        }
                    ?>
                      <a href="<?= e(fluence_href($key, $params)) ?>" <?= $active === 'fluence-' . $key ? 'class="on" aria-current="page"' : '' ?>><?= icon(FLUENCE_SECTIONS[$key][1]) ?><span><?= e($label) ?></span></a>
                    <?php endforeach; ?>
                  </div>
                </details>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
        <details class="personal-menu creators-menu">
          <summary><?= icon('users') ?><span>Creators</span></summary>
          <div class="personal-menu-items">
            <?php
              $onboardingNav = [
                  'index' => ['Overview', 'grid'],
                  'creators' => ['Directory', 'users'],
                  'invites' => ['Invite links', 'send'],
              ];
              if ($u['role'] === 'superadmin') {
                  $onboardingNav += [
                      'forms' => ['Forms', 'list'],
                      'contracts' => ['Contracts', 'edit'],
                      'terms' => ['Terms & Conditions', 'key'],
                      'deals' => ['Deals & invoicing', 'dollar'],
                      'settings' => ['Onboarding settings', 'settings'],
                  ];
              }
              foreach ($onboardingNav as $path => [$label, $glyph]):
            ?>
              <a href="creator-onboarding/admin/<?= e($path) ?>.php"><?= icon($glyph) ?><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
          </div>
        </details>
        <a href="notepad.php" <?= $active === 'notepad' ? 'class="on" aria-current="page"' : '' ?>><?= icon('edit') ?><span>Notepad</span></a>
        <?php if ($u['role'] === 'superadmin'): ?>
          <a class="personal-settings-link <?= $active === 'settings' ? 'on' : '' ?>" href="social-setup.php" <?= $active === 'settings' ? 'aria-current="page"' : '' ?>><?= icon('settings') ?><span>Settings</span></a>
        <?php endif; ?>
      <?php else: ?>
      <?php if (is_staff($u)): ?>
        <?php foreach (['dashboard' => ['Dashboard', 'grid'], 'creators' => ['All Creators', 'users'], 'activity' => ['Recent Activity', 'pulse']] as $navView => [$navLabel, $navIcon]):
            $params = $navView === 'dashboard' ? [] : ['view' => $navView];
            if ($navMonth && $navView !== 'activity') $params['m'] = $navMonth;
            $href = 'dashboard.php' . ($params ? '?' . http_build_query($params) : '');
        ?>
        <a href="<?= e($href) ?>" <?= $active === $navView ? 'class="on" aria-current="page"' : '' ?>><?= icon($navIcon) ?><span><?= e($navLabel) ?></span></a>
        <?php endforeach; ?>
      <?php else: ?>
        <a href="creator.php" class="<?= $active === 'tracker' ? 'on' : '' ?>" <?= $active === 'tracker' ? 'aria-current="page"' : '' ?>><?= icon('target') ?><span>My Tracker</span></a>
      <?php endif; ?>
      <?php if ($u['role'] === 'superadmin'): ?>
        <a href="users.php" class="<?= $active === 'users' ? 'on' : '' ?>" <?= $active === 'users' ? 'aria-current="page"' : '' ?>><?= icon('users') ?><span>Users</span></a>
      <?php endif; ?>

      <?php if(!personal_accounts_mode() && assistant_local()):?><a href="assistant.php" class="<?= $active==='assistant'?'on':'' ?>" <?= $active==='assistant'?'aria-current="page"':'' ?>><?= icon('chat') ?><span>Chats</span></a><?php endif;?>
      <?php endif; ?>
    </nav>
    <div class="me">
      <a class="me-link <?= $active === 'account' ? 'on' : '' ?>" href="account.php" aria-label="Your account" title="Your account" <?= $active === 'account' ? 'aria-current="page"' : '' ?>>
        <?= avatar($u, 'sm') ?>
        <span class="me-txt"><b><?= e($u['name']) ?></b><small><?= e(role_label($u['role'])) ?></small></span>
      </a>
      <a class="iconbtn" href="logout.php" title="Log out" aria-label="Log out"><?= icon('logout') ?></a>
    </div>
  </div>
</header>
<?php endif; ?>
<main class="page" id="main-content" tabindex="-1"><div class="in">
<?php if ($u && !empty($_SESSION['impersonation'])): ?>
<div class="impersonation-banner" role="status"><span><?= icon('eye') ?>You are logged in as <strong><?= e($u['name']) ?></strong>.</span><form method="post" action="impersonate.php"><?= csrf_field() ?><input type="hidden" name="action" value="stop"><button class="btn sm" type="submit"><?= icon('back') ?>Return to admin account</button></form></div>
<?php endif; ?>
<?php if ($f = flash()): ?>
  <div class="flash <?= e($f['type']) ?>" role="status"><?= icon($f['type'] === 'err' ? 'x' : 'check') ?><span><?= e($f['msg']) ?></span></div>
<?php endif;
}

function page_footer(array $scripts = []): void
{
    $v = FL_VERSION;
    ?>
</div></main>
<?php if (!personal_accounts_mode() && assistant_local() && current_user()): $scripts[]='assistant-format.js';$scripts[]='assistant.js';$chatPage=basename($_SERVER['SCRIPT_NAME']??'')==='assistant.php'; ?>
<?php if($chatPage):?><div class="assistant-workspace"><aside class="assistant-chat-sidebar"><div><h2>Your chats</h2><button class="btn sm" type="button" id="assistant-sidebar-new"><?= icon('plus') ?>New chat</button></div><label class="assistant-search"><span class="assistant-sr">Search chats</span><input type="search" id="assistant-search" placeholder="Search conversations…"></label><div id="assistant-chat-list"></div></aside><?php else: ?>
<button type="button" class="assistant-launcher" id="assistant-toggle" aria-label="Open Tyler Hill AI" aria-expanded="false" aria-controls="assistant-window"><?= icon('chat') ?><span>Tyler Hill AI</span></button>
<?php endif; ?>
<section class="assistant-widget assistant-panel <?= $chatPage?'assistant-fullpage':'' ?>" id="assistant-window" role="<?= $chatPage?'region':'dialog' ?>" aria-labelledby="assistant-title" <?= $chatPage?'':'hidden' ?>>
  <div class="assistant-widget-header"><?php if(!$chatPage):?><button type="button" class="iconbtn" id="assistant-back" aria-label="Back to chats" hidden><?= icon('back') ?></button><?php endif;?><span class="assistant-avatar"><?= icon('chat') ?></span><div class="assistant-heading"><b id="assistant-title">Tyler Hill AI</b><small><?= is_staff(current_user())?'Across all creators':'Your tracker' ?> <span>· Read only</span></small></div><?php if(!$chatPage):?><a class="iconbtn" href="assistant.php" aria-label="Open all chats" title="All chats"><?= icon('layers') ?></a><?php endif;?><button type="button" class="iconbtn" id="assistant-new" aria-label="Start a new chat" title="New chat"><?= icon('plus') ?></button><?php if(!$chatPage):?><button type="button" class="iconbtn" id="assistant-close" aria-label="Close assistant"><?= icon('x') ?></button><?php endif; ?></div>
<?php if(!$chatPage):?><div id="assistant-inbox" class="assistant-inbox"><div class="assistant-inbox-intro"><h3>Your conversations</h3><p>Pick up where you left off or start something new.</p></div><label class="assistant-search"><span class="assistant-sr">Search chats</span><input type="search" id="assistant-search" placeholder="Search conversations…"></label><div id="assistant-chat-list"></div><a class="assistant-inbox-footer" href="assistant.php">Open full chat workspace <?= icon('arrow') ?></a></div><?php endif;?>
  <form id="assistant-form">
  <div id="assistant-current-title" class="assistant-current-title"></div>
  <div id="assistant-messages" class="assistant-messages" role="log" aria-label="Conversation" aria-live="polite"></div>
  <div class="assistant-composer"><label class="assistant-sr" for="assistant-question">Your question</label><textarea id="assistant-question" rows="1" maxlength="2000" placeholder="Ask Tyler Hill anything…" required></textarea></div>
  <p class="hint" id="assistant-status" role="status"></p><p class="assistant-footnote">Enter to send · Shift+Enter for a new line</p></form>
  <template id="assistant-welcome"><div class="assistant-welcome"><span class="assistant-welcome-icon"><?= icon('chat') ?></span><h3>A clearer view of your progress.</h3><p>Ask about goals, outstanding tasks or your next steps.</p><div class="assistant-suggestions"><button type="button" data-prompt="What should we focus on next?">What needs attention? <?= icon('arrow') ?></button><button type="button" data-prompt="Summarize progress toward our goals.">Summarize goal progress <?= icon('arrow') ?></button><button type="button" data-prompt="What action items came out of our latest meetings?">Latest meeting actions <?= icon('arrow') ?></button></div><small>Relevant tracker records are shared with xAI when you send a question.</small></div></template>
</section>
<?php if($chatPage):?></div><?php endif; ?>
<?php endif; ?>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script>window.FL_ICONS = <?= js_json(icon_paths()) ?>;</script>
<script src="assets/app.js?v=<?= $v ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="assets/<?= e($s) ?>?v=<?= $v ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** ‹ Month › switcher. $params = other query params to keep (e.g. ['id'=>5]). */
function month_nav(string $month, array $params = []): void
{
    $base = $params ? http_build_query($params) . '&' : '';
    $isNow = $month === date('Y-m');
    ?>
<form class="monthnav" method="get">
  <?php foreach ($params as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <a class="mbtn" href="?<?= e($base) ?>m=<?= e(month_shift($month, -1)) ?>" aria-label="Previous month" data-key="ArrowLeft">‹</a>
  <input type="hidden" name="m" value="<?= e($month) ?>">
  <div class="monthpick-wrap">
    <button class="mpick" type="button" aria-label="Pick month" aria-haspopup="dialog" aria-expanded="false">
      <?= icon('calendar') ?><span><?= e(month_label($month)) ?></span>
    </button>
  </div>
  <a class="mbtn" href="?<?= e($base) ?>m=<?= e(month_shift($month, 1)) ?>" aria-label="Next month" data-key="ArrowRight">›</a>
  <?php if (!$isNow): ?><a class="mtoday" href="?<?= e($base) ?>m=<?= e(date('Y-m')) ?>">Jump to this month</a><?php endif; ?>
</form>
<?php
}
