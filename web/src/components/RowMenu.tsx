"use client";

import { useEffect, useRef, useState } from "react";

export type MenuItem = { label: string; onClick: () => void; danger?: boolean };

export function RowMenu({ items }: { items: MenuItem[] }) {
  const [open, setOpen] = useState(false);
  const [place, setPlace] = useState({ top: 0, left: 0 });
  const root = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    function close(event: MouseEvent) {
      if (!root.current?.contains(event.target as Node)) setOpen(false);
    }
    function hide() {
      setOpen(false);
    }
    document.addEventListener("mousedown", close);
    window.addEventListener("resize", hide);
    window.addEventListener("scroll", hide, true);
    return () => {
      document.removeEventListener("mousedown", close);
      window.removeEventListener("resize", hide);
      window.removeEventListener("scroll", hide, true);
    };
  }, [open]);

  if (!items.length) return null;

  function toggle(event: React.MouseEvent<HTMLButtonElement>) {
    const rect = event.currentTarget.getBoundingClientRect();
    const height = items.length * 38 + 12;
    const top = rect.bottom + height > window.innerHeight ? Math.max(8, rect.top - height) : rect.bottom + 4;
    setPlace({ top, left: rect.right });
    setOpen((value) => !value);
  }

  return (
    <div className="menu" ref={root}>
      <button className="dots" type="button" aria-label="Actions" aria-expanded={open} onClick={toggle}>⋮</button>
      {open ? (
        <div className="menu-pop" role="menu" style={{ top: place.top, left: place.left }}>
          {items.map((item) => (
            <button key={item.label} type="button" className={item.danger ? "danger" : ""} role="menuitem" onClick={() => { setOpen(false); item.onClick(); }}>{item.label}</button>
          ))}
        </div>
      ) : null}
    </div>
  );
}
