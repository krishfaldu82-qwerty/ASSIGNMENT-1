// Slideshow display. Asks the server for the next slide, shows it for SLIDE_SECONDS, repeats.
(function () {
  'use strict';
  var body = document.body;
  var key = body.dataset.key;
  var slideMs = (Number(body.dataset.slide) || 8) * 1000;
  var layers = [document.getElementById('layerA'), document.getElementById('layerB')];
  var caption = document.getElementById('caption');
  var idle = document.getElementById('idle');
  var idleNote = document.getElementById('idleNote');
  var idleNoteDefault = idleNote.textContent;
  var front = 0;

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function fetchNext() {
    return fetch('api/next.php?key=' + encodeURIComponent(key), { cache: 'no-store' })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (data) { return data.item; });
  }

  // Wait until the image has fully loaded so we never show a half-loaded or blank slide.
  function preload(url) {
    return new Promise(function (resolve, reject) {
      var img = new Image();
      var timer = setTimeout(function () { reject(new Error('timeout')); }, 15000);
      img.onload = function () { clearTimeout(timer); resolve(); };
      img.onerror = function () { clearTimeout(timer); reject(new Error('load failed')); };
      img.src = url;
    });
  }

  function show(item) {
    var back = 1 - front;
    layers[back].src = item.url;
    layers[back].classList.add('on');
    layers[front].classList.remove('on');
    front = back;
    caption.textContent = item.kind === 'replay' ? item.name + ', welcome back' : item.name;   // textContent: names are untrusted
    caption.classList.add('on');
  }

  function setIdle(on, note) {
    idle.classList.toggle('on', on);
    idleNote.textContent = note || idleNoteDefault;
    if (on) caption.classList.remove('on');
  }

  async function run() {
    for (;;) {
      var item = null;
      try {
        item = await fetchNext();
      } catch (err) {
        setIdle(true, 'Reconnecting to the server...');
        await sleep(3000);
        continue;
      }
      if (!item) {
        setIdle(true);
        await sleep(2000);
        continue;
      }
      try {
        await preload(item.url);
      } catch (err) {
        continue;                       // photo was deleted or broken: skip to the next one straight away
      }
      setIdle(false);
      show(item);
      await sleep(slideMs);
    }
  }

  document.addEventListener('click', function () {
    if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
      document.documentElement.requestFullscreen().catch(function () {});
    }
  });

  run();
})();
