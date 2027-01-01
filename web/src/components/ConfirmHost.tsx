"use client";

import { useEffect, useState } from "react";

type Pending = { message: string; resolve: (yes: boolean) => void };

let opener: ((message: string) => Promise<boolean>) | null = null;

export function askConfirm(message: string): Promise<boolean> {
  if (!opener) return Promise.resolve(false);
  return opener(message);
}

export function ConfirmHost() {
  const [pending, setPending] = useState<Pending | null>(null);

  useEffect(() => {
    opener = (message) => new Promise((resolve) => setPending({ message, resolve }));
    return () => { opener = null; };
  }, []);

  if (!pending) return null;

  function close(yes: boolean) {
    pending?.resolve(yes);
    setPending(null);
  }

  return (
    <div className="modal-back" role="presentation">
      <div className="modal" role="alertdialog" aria-modal="true" aria-label="Please confirm">
        <h2>Please confirm</h2>
        <p>{pending.message}</p>
        <div className="row">
          <button className="btn light" type="button" onClick={() => close(false)}>No</button>
          <button className="btn danger" type="button" onClick={() => close(true)}>Yes, delete</button>
        </div>
      </div>
    </div>
  );
}
