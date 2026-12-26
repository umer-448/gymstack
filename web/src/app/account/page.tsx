"use client";

import { FormEvent, useEffect, useState } from "react";
import { api, authToken, currentUser, Row, saveSession } from "@/lib/api";

export default function AccountPage() {
  const [user, setUser] = useState<Row | null>(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    api("/auth/me").then((json) => setUser(json.data)).catch((caught) => setError(caught.message));
  }, []);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    setMessage("");
    const body: Row = {
      name: form.get("name"),
      email: form.get("email"),
      phone: form.get("phone"),
    };
    if (form.get("password")) {
      body.password = form.get("password");
      body.current_password = form.get("current_password");
    }
    try {
      const json = await api("/auth/profile", { method: "PATCH", body: JSON.stringify(body) });
      saveSession(authToken(), json.data);
      window.dispatchEvent(new Event("gymstack-user"));
      setUser(json.data);
      setMessage("Profile saved.");
      event.currentTarget.reset();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save profile");
    }
  }

  const saved = user || currentUser();

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">Signed in</p>
          <h1>Profile</h1>
        </div>
      </div>
      {error ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <form className="panel stack" onSubmit={onSubmit} style={{ maxWidth: 480 }} key={`${saved?.name || ""}-${saved?.email || ""}-${saved?.phone || ""}`}>
        <label>Name<input name="name" required defaultValue={saved?.name || ""} /></label>
        <label>Email<input name="email" type="email" required defaultValue={saved?.email || ""} /></label>
        <label>Phone<input name="phone" defaultValue={saved?.phone || ""} /></label>
        <label>Current password<input name="current_password" type="password" autoComplete="current-password" /></label>
        <label>New password<input name="password" type="password" minLength={8} autoComplete="new-password" /></label>
        <p className="muted">Leave the password blank if you only want to change your name or email.</p>
        <button className="btn">Save profile</button>
      </form>
    </div>
  );
}
