"use client";

import { FormEvent, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { api, currentUser, Row } from "@/lib/api";

export default function PlatformPage() {
  const router = useRouter();
  const [gyms, setGyms] = useState<Row[]>([]);
  const [plans, setPlans] = useState<Row[]>([]);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  async function load() {
    const [gymJson, planJson] = await Promise.all([api("/platform/gyms"), api("/platform/plans")]);
    setGyms(gymJson.data);
    setPlans(planJson.data);
  }

  useEffect(() => {
    const user = currentUser();
    if (!user?.is_platform) {
      router.replace("/login");
      return;
    }
    load().catch((caught) => setError(caught.message));
  }, [router]);

  async function createGym(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await api("/platform/gyms", {
        method: "POST",
        body: JSON.stringify({
          name: form.get("name"),
          city: form.get("city"),
          phone: form.get("phone"),
          branch_name: form.get("branch_name"),
          plan_id: Number(form.get("plan_id")),
          admin_name: form.get("admin_name"),
          admin_email: form.get("admin_email"),
          admin_password: form.get("admin_password"),
          mark_paid: true,
        }),
      });
      setMessage("Gym opened. The admin can sign in now.");
      event.currentTarget.reset();
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not open the gym");
    }
  }

  return (
    <main className="main">
      <div className="top">
        <div>
          <p className="muted">Platform</p>
          <h1>Gyms</h1>
        </div>
        <a className="btn light" href="/login">Switch user</a>
      </div>
      {error ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <div className="split">
        <section className="panel">
          <table>
            <thead><tr><th>Gym</th><th>City</th><th>License</th><th>Status</th></tr></thead>
            <tbody>
              {gyms.map((gym) => (
                <tr key={gym.id}>
                  <td>{gym.name}</td>
                  <td>{gym.city}</td>
                  <td>{gym.license_ends_at}</td>
                  <td>{gym.license_expired ? "Expired" : "Active"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
        <form className="panel" onSubmit={createGym} style={{ display: "grid", gap: 10 }}>
          <h2>Open a gym</h2>
          <label>Gym name<input name="name" required /></label>
          <label>City<input name="city" /></label>
          <label>Phone<input name="phone" /></label>
          <label>Branch<input name="branch_name" placeholder="Main branch" /></label>
          <label>Plan
            <select name="plan_id" required>
              {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name}</option>)}
            </select>
          </label>
          <label>Admin name<input name="admin_name" required /></label>
          <label>Admin email<input name="admin_email" type="email" required /></label>
          <label>Admin password<input name="admin_password" type="password" required minLength={8} /></label>
          <button className="btn">Create gym</button>
        </form>
      </div>
    </main>
  );
}
