"use client";

import { FormEvent, useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { publicApi, Row } from "@/lib/api";

export default function PayPage() {
  const params = useParams<{ token: string }>();
  const token = String(params.token || "");
  const [info, setInfo] = useState<Row | null>(null);
  const [error, setError] = useState("");
  const [done, setDone] = useState(false);

  useEffect(() => {
    publicApi(`/public/pay/${token}`).then((json) => setInfo(json.data)).catch((caught) => setError(caught.message));
  }, [token]);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      await publicApi(`/public/pay/${token}`, { method: "POST", body: form });
      setDone(true);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not send the proof");
    }
  }

  return (
    <main className="hero">
      <p className="muted">{info?.gym || "Gym"}</p>
      <h1>Fee</h1>
      {info ? <p>{info.member} · {info.membership_no} · {info.package || "Package"} · due {info.due_date || "—"} · Rs {info.amount}</p> : null}
      {done ? <p>Proof sent. The desk will approve it before the due date moves.</p> : null}
      {error ? <p className="error">{error}</p> : null}
      {info && !done ? (
        <form className="panel stack" onSubmit={onSubmit}>
          <h2>Transfer to</h2>
          {(info.banks || []).map((bank: Row) => (
            <p key={bank.id}>{bank.bank_name} · {bank.account_title} · {bank.account_number}</p>
          ))}
          <label>Amount<input name="amount" type="number" min={1} required defaultValue={info.amount} /></label>
          <label>Note<input name="note" /></label>
          <label>Proof<input name="proof" type="file" accept="image/*,.pdf" /></label>
          <button className="btn">Send proof</button>
        </form>
      ) : null}
    </main>
  );
}
