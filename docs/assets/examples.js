const selector = document.querySelector('#file');
const source = document.querySelector('#source');
const copy = document.querySelector('#copy');
const feedback = document.querySelector('#feedback');
let active;

async function showExample() {
  active?.abort();
  const request = new AbortController();
  active = request;
  copy.disabled = true;
  feedback.textContent = '';
  try {
    const response = await fetch(selector.value, { signal: request.signal });
    if (!response.ok) throw new Error('Sample temporarily unavailable');
    const text = await response.text();
    if (active !== request) return;
    source.textContent = text;
    copy.disabled = !navigator.clipboard;
  } catch (error) {
    if (error.name !== 'AbortError' && active === request) {
      source.textContent = 'Open the individual example link or download the ZIP.';
    }
  }
}

selector.addEventListener('change', showExample);
copy.addEventListener('click', async () => {
  try {
    await navigator.clipboard.writeText(source.textContent);
    feedback.textContent = 'Copied.';
  } catch {
    feedback.textContent = 'Select the code below to copy it.';
  }
});
showExample();
