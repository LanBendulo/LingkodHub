import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Open/close state for a dropdown menu (Bootstrap's JavaScript isn't loaded, so menus are driven by React).
 * Put `ref` on the element that holds both the button and the menu; clicking outside it or pressing Escape closes it.
 */
export const useDropdown = () => {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const onPointerDown = (event) => {
      if (ref.current && !ref.current.contains(event.target)) setOpen(false);
    };
    const onKeyDown = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open]);

  const toggle = useCallback(() => setOpen((value) => !value), []);
  const close = useCallback(() => setOpen(false), []);

  return { open, ref, toggle, close };
};

/** Props for a Bootstrap `.dropdown-menu` controlled by useDropdown (positions it under the button, right-aligned). */
export const dropdownMenuProps = (open, extraClass = '') => ({
  className: `dropdown-menu dropdown-menu-end ${extraClass} ${open ? 'show' : ''}`.trim(),
  'data-bs-popper': 'static',
});
