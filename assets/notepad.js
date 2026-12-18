(() => {
  const form = document.querySelector('#note-editor');
  if (!form) return;

  const body = document.querySelector('#note-body');
  const taskList = document.querySelector('#note-tasks');
  const addTask = document.querySelector('#add-note-task');
  const preview = document.querySelector('#note-preview');
  const previewToggle = document.querySelector('#note-preview-toggle');
  const status = document.querySelector('#note-status');
  let dirty = false;

  function markDirty() {
    dirty = true;
    status.textContent = 'Unsaved changes';
  }

  function updateTasks() {
    const rows = [...taskList.querySelectorAll('.notepad-task')];
    let completed = 0;
    rows.forEach((row, index) => {
      const checkbox = row.querySelector('[type=checkbox]');
      const input = row.querySelector('[type=text]');
      checkbox.name = 'tasks[' + index + '][done]';
      input.name = 'tasks[' + index + '][text]';
      row.classList.toggle('completed', checkbox.checked);
      if (checkbox.checked) completed++;
    });
    document.querySelector('#task-count').textContent = completed + ' of ' + rows.length + ' complete';
    const progress = document.querySelector('#task-progress');
    progress.max = Math.max(rows.length, 1);
    progress.value = completed;
    addTask.disabled = rows.length >= 100;
  }

  function appendFormatted(element, text) {
    const segments = text.split(/(\*\*[^*]+\*\*|\*[^*]+\*)/g);
    segments.forEach(segment => {
      if (!segment) return;
      const tag = segment.startsWith('**') && segment.endsWith('**') ? 'strong'
        : segment.startsWith('*') && segment.endsWith('*') ? 'em' : null;
      if (!tag) {
        element.append(document.createTextNode(segment));
        return;
      }
      const node = document.createElement(tag);
      node.textContent = segment.slice(tag === 'strong' ? 2 : 1, tag === 'strong' ? -2 : -1);
      element.append(node);
    });
  }

  function renderPreview() {
    preview.replaceChildren();
    let list = null;
    body.value.split('\n').forEach(line => {
      if (line.startsWith('- ')) {
        if (!list) {
          list = document.createElement('ul');
          preview.append(list);
        }
        const item = document.createElement('li');
        appendFormatted(item, line.slice(2));
        list.append(item);
        return;
      }
      list = null;
      const heading = line.match(/^(#{1,3})\s+(.*)$/);
      const block = document.createElement(heading ? 'h' + (heading[1].length + 1) : 'p');
      appendFormatted(block, heading ? heading[2] : line || '\u00a0');
      preview.append(block);
    });
  }

  function togglePreview(show) {
    body.hidden = show;
    preview.hidden = !show;
    previewToggle.setAttribute('aria-pressed', String(show));
    previewToggle.textContent = show ? 'Edit text' : 'Preview';
    if (show) renderPreview();
  }

  form.addEventListener('input', () => {
    markDirty();
    updateTasks();
  });

  addTask.addEventListener('click', () => {
    const row = document.querySelector('#notepad-task-template').content.cloneNode(true);
    const input = row.querySelector('[type=text]');
    taskList.append(row);
    updateTasks();
    markDirty();
    input.focus();
  });

  taskList.addEventListener('click', event => {
    const button = event.target.closest('[data-remove-task]');
    if (!button) return;
    button.closest('.notepad-task').remove();
    updateTasks();
    markDirty();
  });

  form.querySelectorAll('[data-format]').forEach(button => {
    button.addEventListener('click', () => {
      togglePreview(false);
      const start = body.selectionStart;
      const end = body.selectionEnd;
      const selected = body.value.slice(start, end);
      const format = button.dataset.format;
      if (format === 'bold' || format === 'italic') {
        const marker = format === 'bold' ? '**' : '*';
        body.setRangeText(marker + (selected || 'text') + marker, start, end, 'end');
      } else {
        const lineStart = body.value.lastIndexOf('\n', start - 1) + 1;
        const prefix = format === 'heading' ? '## ' : '- ';
        body.setRangeText(prefix, lineStart, lineStart, 'end');
      }
      body.focus();
      markDirty();
    });
  });

  previewToggle.addEventListener('click', () => togglePreview(preview.hidden));
  form.addEventListener('submit', event => {
    if (event.submitter?.value === 'delete' && !window.confirm('Permanently delete this note?')) {
      event.preventDefault();
      return;
    }
    dirty = false;
  });
  window.addEventListener('beforeunload', event => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });
  form.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      form.requestSubmit(form.querySelector('[value=save]'));
    }
  });
  updateTasks();
})();
