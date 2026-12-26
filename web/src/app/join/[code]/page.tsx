"use client";

import { FormEvent, useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { publicApi, Row } from "@/lib/api";

export default function JoinPage() {
  const params = useParams<{ code: string }>();
  const code = String(params.code || "");
  const [info, setInfo] = useState<Row | null>(null);
  const [error, setError] = useState("");
  const [done, setDone] = useState(false);

  useEffect(() => {
    publicApi(`/public/join/${code}`).then((json) => setInfo(json.data)).catch((caught) => setError(caught.message));
  }, [code]);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      await publicApi(`/public/join/${code}`, {
        method: "POST",
        body: JSON.stringify({
          name: form.get("name"),
          phone: form.get("phone"),
          email: form.get("email"),
          gender: form.get("gender"),
          package_id: form.get("package_id") ? Number(form.get("package_id")) : undefined,
          notes: form.get("notes"),
        }),
      });
      setDone(true);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not send the form");
    }
  }

  return (
    <main className="hero">
      <p className="muted">{info?.gym?.name || "Gym"} · {info?.branch?.name || "Branch"}</p>
      <h1>Join</h1>
      {done ? <p>Request sent. The desk will approve it.</p> : null}
      {error ? <p className="error">{error}</p> : null}
      {info && !done ? (
        <form className="panel stack" onSubmit={onSubmit}>
          <label>Name<input name="name" required /></label>
          <label>Phone<input name="phone" required /></label>
          <label>Email<input name="email" type="email" /></label>
          <label>Gender
            <select name="gender"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select>
          </label>
          <label>Package
            <select name="package_id">
              <option value="">I will choose at the desk</option>
              {(info.packages || []).map((item: Row) => <option key={item.id} value={item.id}>{item.name} · Rs {item.fee}</option>)}
            </select>
          </label>
          <label>Notes<textarea name="notes" /></label>
          <button className="btn">Send request</button>
        </form>
      ) : null}
    </main>
  );
}
