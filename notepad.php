<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login(['superadmin', 'admin']);
if (!personal_accounts_mode()) redirect(home_for($user));
header('Cache-Control: private, no-store');

$owner = (int)$user['id'];
$archived = ($_GET['view'] ?? '') === 'archive';
$selected = isset($_GET['id']) ? max(0, (int)$_GET['id']) : null;
$find = static fn(int $id) => q('SELECT * FROM notepad_notes WHERE id=? AND user_id=?', [$id, $owner])->fetch();
$link = static fn(int $id, bool $archive = false) => 'notepad.php?' . http_build_query(['id'=>$id] + ($archive ? ['view'=>'archive'] : []));
$error = '';
$draft = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = max(0, (int)($_POST['id'] ?? 0));
    $existing = $id ? $find($id) : null;
    if ($id && !$existing) {
        http_response_code(404);
        exit('Note not found.');
    }
    $action = $_POST['action'] ?? 'save';
    $revision = (int)($_POST['revision'] ?? 0);
    if ($action === 'delete' && $existing) {
        $deleted = q('DELETE FROM notepad_notes WHERE id=? AND user_id=? AND revision=?', [$id, $owner, $revision]);
        flash($deleted->rowCount() ? 'Note deleted.' : 'The note changed in another tab. Reopen it before deleting.', $deleted->rowCount() ? 'ok' : 'err');
        redirect('notepad.php' . ($archived ? '?view=archive' : ''));
    }

    $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200) ?: 'Untitled note';
    $body = mb_substr((string)($_POST['body'] ?? ''), 0, 100000);
    $tasks = [];
    foreach (array_slice((array)($_POST['tasks'] ?? []), 0, 100) as $task) {
        if (!is_array($task)) continue;
        $text = mb_substr(trim((string)($task['text'] ?? '')), 0, 300);
        if ($text !== '') $tasks[] = ['text'=>$text, 'done'=>!empty($task['done'])];
    }
    $pinned = empty($_POST['pinned']) ? 0 : 1;
    $isArchived = $action === 'archive' ? 1 : ($action === 'restore' ? 0 : (int)($existing['archived'] ?? 0));
    $checklist = json_encode($tasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $timestamp = now();
    if (!$existing || $action === 'duplicate') {
        if ($action === 'duplicate') $title = mb_substr($title . ' (copy)', 0, 200);
        q('INSERT INTO notepad_notes (user_id,title,body,checklist,pinned,archived,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [$owner,$title,$body,$checklist,$pinned,$isArchived,$timestamp,$timestamp]);
        redirect($link((int)db()->lastInsertId(), (bool)$isArchived));
    }
    $updated = q('UPDATE notepad_notes SET title=?,body=?,checklist=?,pinned=?,archived=?,updated_at=?,revision=revision+1 WHERE id=? AND user_id=? AND revision=?',
        [$title,$body,$checklist,$pinned,$isArchived,$timestamp,$id,$owner,$revision]);
    if ($updated->rowCount()) redirect($link($id, (bool)$isArchived));
    http_response_code(409);
    $error = 'This note changed in another tab. Your unsaved edits are below. Duplicate them into a new note or reopen the saved version.';
    $draft = array_replace($existing, ['title'=>$title,'body'=>$body,'checklist'=>$checklist,'pinned'=>$pinned,'revision'=>$revision]);
    $selected = $id;
}

$search = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 200));
$notes = q('SELECT * FROM notepad_notes WHERE user_id=? AND archived=? ORDER BY pinned DESC, updated_at DESC, id DESC', [$owner, (int)$archived])->fetchAll();
if ($search !== '') $notes = array_values(array_filter($notes, static function ($note) use ($search) {
    return mb_stripos($note['title'] . "\n" . $note['body'] . "\n" . $note['checklist'], $search) !== false;
}));
if ($selected === null) $selected = (int)($notes[0]['id'] ?? 0);
$note = $draft ?? ($selected ? $find($selected) : null);
if ($selected && !$note) {
    http_response_code(404);
    exit('Note not found.');
}
$tasks = json_decode($note['checklist'] ?? '[]', true) ?: [];
$updated = $note ? date('M j, Y · g:i A', strtotime($note['updated_at'])) : null;
page_header('Notepad', 'notepad');
?>
<div class="personal notepad">
  <header class="personal-heading">
    <div><h1>Notepad</h1><p>Capture ideas, meeting notes and your daily to-dos.</p></div>
    <a class="btn primary" href="notepad.php?id=0"><?= icon('plus') ?> New note</a>
  </header>
  <div class="notepad-grid">
    <aside class="panel notepad-library" aria-label="Your notes">
      <nav class="notepad-tabs" aria-label="Note views">
        <a href="notepad.php" <?= !$archived ? 'aria-current="page"' : '' ?>>Notes</a>
        <a href="notepad.php?view=archive" <?= $archived ? 'aria-current="page"' : '' ?>>Archive</a>
      </nav>
      <form class="notepad-search" method="get">
        <?php if ($archived): ?><input type="hidden" name="view" value="archive"><?php endif; ?>
        <input class="field" type="search" name="q" placeholder="Search notes" aria-label="Search notes" value="<?= e($search) ?>">
        <button class="btn" type="submit" aria-label="Search"><?= icon('search') ?></button>
      </form>
      <div class="notepad-list">
        <?php foreach ($notes as $item):
          $items = json_decode($item['checklist'], true) ?: [];
          $done = count(array_filter($items, static fn($task) => $task['done']));
          $preview = trim(preg_replace('/\s+/', ' ', $item['body']));
        ?>
          <a class="notepad-item" href="<?= e($link((int)$item['id'], $archived)) ?>" <?= (int)$item['id'] === $selected ? 'aria-current="page"' : '' ?>>
            <strong><?= e($item['title']) ?><?php if ($item['pinned']): ?> <span class="note-pin">Pinned</span><?php endif; ?></strong>
            <span><?= e(mb_substr($preview, 0, 100) ?: ($items ? $done . ' of ' . count($items) . ' tasks completed' : 'Empty note')) ?></span>
            <small><?= e(date('M j, Y', strtotime($item['updated_at']))) ?><?php if ($items): ?> · <?= $done ?>/<?= count($items) ?> tasks<?php endif; ?></small>
          </a>
        <?php endforeach; ?>
        <?php if (!$notes): ?><p class="notepad-empty"><?= $search !== '' ? 'No notes match your search.' : ($archived ? 'No archived notes.' : 'Your saved notes will appear here.') ?></p><?php endif; ?>
      </div>
    </aside>
    <form id="note-editor" class="panel notepad-editor" method="post" action="<?= e($link($selected, $archived)) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $selected ?>">
      <input type="hidden" name="revision" value="<?= (int)($note['revision'] ?? 0) ?>">
      <?php if ($error): ?><div class="flash err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <div class="notepad-editor-top">
        <span id="note-status" role="status"><?= $updated ? 'Saved · ' . e($updated) : 'New note' ?></span>
        <label class="notepad-pin"><input type="checkbox" name="pinned" value="1" <?= !empty($note['pinned']) ? 'checked' : '' ?>> Pin note</label>
      </div>
      <input class="notepad-title" name="title" maxlength="200" placeholder="Untitled note" aria-label="Note title" value="<?= e($note['title'] ?? '') ?>">
      <div class="notepad-format" role="group" aria-label="Note formatting">
        <button class="btn sm" type="button" data-format="bold" title="Bold"><b>B</b></button>
        <button class="btn sm" type="button" data-format="italic" title="Italic"><i>I</i></button>
        <button class="btn sm" type="button" data-format="heading">Heading</button>
        <button class="btn sm" type="button" data-format="bullet"><?= icon('list') ?> List</button>
        <button class="btn sm" type="button" id="note-preview-toggle" aria-pressed="false">Preview</button>
      </div>
      <textarea class="notepad-body" id="note-body" name="body" maxlength="100000" placeholder="Start writing…" aria-label="Note text"><?= e($note['body'] ?? '') ?></textarea>
      <div class="notepad-preview" id="note-preview" hidden></div>
      <section class="notepad-tasks">
        <div class="notepad-task-heading"><h2>Checklist</h2><span id="task-count"></span></div>
        <progress id="task-progress" value="0" max="1" aria-label="Checklist progress"></progress>
        <div id="note-tasks">
          <?php foreach ($tasks as $i => $task): ?>
            <div class="notepad-task">
              <input type="checkbox" name="tasks[<?= $i ?>][done]" value="1" aria-label="Complete task" <?= $task['done'] ? 'checked' : '' ?>>
              <input type="text" name="tasks[<?= $i ?>][text]" value="<?= e($task['text']) ?>" maxlength="300" aria-label="Task description" placeholder="Add a to-do">
              <button type="button" class="btn sm" data-remove-task aria-label="Remove task"><?= icon('x') ?></button>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn sm" id="add-note-task"><?= icon('plus') ?> Add to-do</button>
      </section>
      <footer class="notepad-actions">
        <?php if ($note): ?>
          <button class="btn sm" name="action" value="duplicate"><?= icon('copy') ?> Duplicate</button>
          <button class="btn sm" name="action" value="<?= $note['archived'] ? 'restore' : 'archive' ?>"><?= $note['archived'] ? 'Restore' : 'Archive' ?></button>
          <button class="btn sm notepad-delete" name="action" value="delete"><?= icon('trash') ?> Delete</button>
        <?php endif; ?>
        <button class="btn primary" type="submit" name="action" value="save"><?= icon('check') ?> Save note</button>
      </footer>
    </form>
  </div>
</div>
<template id="notepad-task-template">
  <div class="notepad-task">
    <input type="checkbox" value="1" aria-label="Complete task">
    <input type="text" maxlength="300" placeholder="Add a to-do" aria-label="Task description">
    <button type="button" class="btn sm" data-remove-task aria-label="Remove task"><?= icon('x') ?></button>
  </div>
</template>
<?php page_footer(['notepad.js']); ?>
