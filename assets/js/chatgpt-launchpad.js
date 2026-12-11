'use strict';
document.addEventListener('DOMContentLoaded', () => {
  const button = document.querySelector('[data-chatgpt-copy]');
  const field = document.getElementById('chatgpt-context');
  const status = document.querySelector('[data-chatgpt-copy-status]');
  if (!button || !field || !status) return;
  button.addEventListener('click', async () => {
    try {
      if (!navigator.clipboard || !navigator.clipboard.writeText) throw new Error('Clipboard unavailable');
      await navigator.clipboard.writeText(field.value);
      status.textContent = 'Copied. Review your destination before pasting into ChatGPT.';
    } catch {
      field.focus();
      field.select();
      status.textContent = 'Select and copy the text manually.';
    }
  });
});
