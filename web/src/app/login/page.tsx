"use client";

import { FormEvent, useState } from "react";
import { useRouter } from "next/navigation";
import { api, saveSession } from "@/lib/api";

export default function LoginPage() {
  const router = useRouter();
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const json = await api("/auth/login", {
        method: "POST",
        body: JSON.stringify({
          email: form.get("email"),
          password: form.get("password"),
        }),
      });
      saveSession(json.data.token, json.data.user);
      router.push(json.data.user.is_platform ? "/platform" : "/desk");
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Login failed");
    } finally {
      setPending(false);
    }
  }

  return (
    <main className="hero">
      <h1>Sign in</h1>
      <p className="muted">Platform owner or gym staff. Demo passwords are in the README.</p>
      <form className="panel" onSubmit={onSubmit} style={{ display: "grid", gap: 12, maxWidth: 420 }}>
        <label>Email<input name="email" type="email" required defaultValue="admin@northside.test" /></label>
        <label>Password<input name="password" type="password" required defaultValue="Northside@123" /></label>
        {error ? <p className="error">{error}</p> : null}
        <button className="btn" disabled={pending}>{pending ? "Signing in" : "Enter the desk"}</button>
      </form>
    </main>
  );
}
