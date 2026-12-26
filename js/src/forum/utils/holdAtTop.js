const OPENING_MS = 400;

export default function holdAtTop(dialog) {
  const scroller = dialog.closest('.ModalManager');
  const hold = () => (scroller.scrollTop = 0);

  scroller?.addEventListener('scroll', hold);
  setTimeout(() => scroller?.removeEventListener('scroll', hold), OPENING_MS);
}
