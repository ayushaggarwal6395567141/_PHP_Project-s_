// Early feedback only. The server repeats every check.
(function () {
  const form = document.getElementById('upload-form');
  const input = form.querySelector('input[type=file]');
  const error = document.getElementById('file-error');
  const button = form.querySelector('button');

  function problem() {
    const files = Array.from(input.files);
    if (files.length > Number(form.dataset.maxFiles)) return 'Choose at most ' + form.dataset.maxFiles + ' photos.';
    const big = files.find((f) => f.size > Number(form.dataset.maxBytes));
    return big ? '"' + big.name + '" is too large.' : '';
  }

  input.addEventListener('change', () => {
    error.textContent = problem();
    error.hidden = !error.textContent;
  });

  form.addEventListener('submit', (event) => {
    if (problem()) { event.preventDefault(); return; }
    button.disabled = true;
    button.textContent = 'Uploading…';
  });

  window.addEventListener('pageshow', () => {
    button.disabled = false;
    button.textContent = 'Upload and show';
  });
})();
