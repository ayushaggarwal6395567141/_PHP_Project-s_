// Plays one upload at a time, in the order uploads completed.
(function () {
  const idle = document.getElementById('idle');
  const slide = document.getElementById('slide');
  const caption = document.getElementById('caption');
  const duration = Number(document.body.dataset.seconds) * 1000;
  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

  // The cursor survives a page reload so nothing is skipped or repeated.
  function readCursor() {
    try { return Number(sessionStorage.getItem('cursor') ?? -1); } catch { return -1; }
  }
  function saveCursor(value) {
    try { sessionStorage.setItem('cursor', String(value)); } catch { /* private mode */ }
  }

  function showIdle() {
    idle.hidden = false;
    slide.hidden = true;
    caption.hidden = true;
  }

  // A photo that was hidden or deleted after queueing returns 404 and is skipped.
  function load(id) {
    return new Promise((resolve) => {
      const img = new Image();
      img.onload = () => resolve(img.src);
      img.onerror = () => resolve(null);
      img.src = 'photo.php?id=' + id;
    });
  }

  async function play(batch) {
    for (const photo of batch.photos) {
      const src = await load(photo.id);
      if (!src) continue;
      slide.src = src;
      caption.textContent = batch.name + (photo.isNew ? '' : ' (from an earlier visit)');
      idle.hidden = true;
      slide.hidden = false;
      caption.hidden = false;
      await sleep(duration);
    }
  }

  async function run() {
    let cursor = readCursor();
    for (;;) {
      try {
        const res = await fetch('api/next.php?after=' + cursor, { cache: 'no-store' });
        if (res.status === 403) { location.reload(); return; }
        if (!res.ok) throw new Error(res.status);
        const data = await res.json();
        cursor = data.cursor;
        if (data.batch) {
          await play(data.batch);
          saveCursor(cursor); // saved after playing, so a reload replays an unfinished upload
          continue;
        }
        saveCursor(cursor);
        showIdle();
      } catch (e) {
        // Network or server trouble: keep the screen running and retry.
      }
      await sleep(2000);
    }
  }

  run();
})();
