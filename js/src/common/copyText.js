/**
 * @returns {Promise<void>} rejected when the browser gives no access to the clipboard
 */
export default function copyText(text) {
  return navigator.clipboard ? navigator.clipboard.writeText(text).catch(() => copyFromField(text)) : copyFromField(text);
}

function copyFromField(text) {
  const field = document.createElement('textarea');

  field.value = text;
  field.className = 'sr-only';
  document.body.appendChild(field);
  field.select();

  const copied = document.execCommand('copy');

  field.remove();

  return copied ? Promise.resolve() : Promise.reject(new Error('copy'));
}
