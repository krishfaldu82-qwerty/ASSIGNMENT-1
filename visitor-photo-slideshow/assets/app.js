// Dashboard upload box: drag & drop or choose, then send photos one at a time with a progress bar for each.
(function () {
  'use strict';
  var root = document.getElementById('uploader');
  if (!root) return;

  var input = document.getElementById('picker');
  var drop = document.getElementById('drop');
  var list = root.querySelector('.file-list');
  var csrf = root.dataset.csrf;
  var maxBytes = Number(root.dataset.maxBytes);
  var maxMb = root.dataset.maxMb;
  var maxFiles = Number(root.dataset.maxFiles);
  var allowed = ['image/jpeg', 'image/png', 'image/webp'];
  var chain = Promise.resolve();      // one global line: photos are always sent one after another
  var sentAny = false;

  input.addEventListener('change', function () {
    var files = Array.prototype.slice.call(input.files);
    input.value = '';                 // lets the same file be chosen again later
    handle(files);
  });

  ['dragenter', 'dragover'].forEach(function (t) {
    drop.addEventListener(t, function (ev) { ev.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (t) {
    drop.addEventListener(t, function (ev) { ev.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (ev) {
    handle(Array.prototype.slice.call(ev.dataTransfer.files));
  });

  function handle(files) {
    if (!files.length) return;
    if (files.length > maxFiles) {
      files = files.slice(0, maxFiles);
      addNote('Only the first ' + maxFiles + ' photos were used.');
    }
    files.forEach(function (file) {
      var row = addRow(file);
      chain = chain.then(function () { return send(file, row); });
    });
    chain = chain.then(finish);
  }

  function addNote(text) {
    var li = document.createElement('li');
    li.textContent = text;            // textContent, never innerHTML
    list.appendChild(li);
    return li;
  }

  function finish() {
    var old = list.querySelector('.done-note');
    if (old) old.remove();
    if (!sentAny) return;
    var li = addNote('All done. ');
    li.className = 'done-note';
    var a = document.createElement('a');
    a.href = 'my.php';
    a.textContent = 'See them in My photos';
    li.appendChild(a);
  }

  function addRow(file) {
    var li = document.createElement('li');
    var name = document.createElement('div');
    name.className = 'name';
    name.textContent = file.name;     // file names are untrusted
    var bar = document.createElement('progress');
    bar.max = 100; bar.value = 0;
    var status = document.createElement('div');
    status.className = 'status';
    status.textContent = 'Waiting';
    li.appendChild(name); li.appendChild(bar); li.appendChild(status);
    list.appendChild(li);
    return { bar: bar, status: status };
  }

  function fail(row, message) {
    row.bar.hidden = true;
    row.status.className = 'status bad';
    row.status.textContent = message;
  }

  function send(file, row) {
    return new Promise(function (resolve) {
      // These checks only save a wasted upload. The server checks everything again.
      if (allowed.indexOf(file.type) === -1) {
        fail(row, 'Only JPEG, PNG or WebP photos are allowed. (iPhone: choose "Most Compatible" or share as JPEG.)');
        return resolve();
      }
      if (file.size > maxBytes) {
        fail(row, 'This photo is larger than ' + maxMb + ' MB.');
        return resolve();
      }
      row.status.textContent = 'Uploading';
      var data = new FormData();
      data.append('photo', file);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'upload.php');
      xhr.setRequestHeader('X-CSRF-Token', csrf);
      xhr.upload.onprogress = function (ev) {
        if (ev.lengthComputable) row.bar.value = (ev.loaded / ev.total) * 100;
      };
      xhr.onload = function () {
        var res = {};
        try { res = JSON.parse(xhr.responseText); } catch (err) { /* not JSON */ }
        if (xhr.status === 200 && res.ok) {
          sentAny = true;
          row.bar.value = 100;
          row.status.className = 'status ok';
          row.status.textContent = res.ahead > 0
            ? 'Uploaded. On screen in about ' + Math.max(1, res.eta_seconds) + ' seconds.'
            : 'Uploaded. It is on screen now.';
          if (res.replays > 0) {
            addNote('Welcome back! ' + res.replays + ' of your earlier photos will play after this one.');
          }
        } else {
          fail(row, res.error || 'Upload failed (error ' + xhr.status + ').');
          if (xhr.status === 401) { window.location.href = 'login.php'; }
        }
        resolve();
      };
      xhr.onerror = function () {
        fail(row, 'Network problem. Check your connection and choose the photo again.');
        resolve();
      };
      xhr.send(data);
    });
  }
})();
