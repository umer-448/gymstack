"use client";

import { FormEvent, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { api, currentUser, Row } from "@/lib/api";

const emptyGym = { name: "", city: "", phone: "", branch_name: "", plan_id: "", admin_name: "", admin_email: "", admin_password: "" };

export default function PlatformPage() {
  const router = useRouter();
  const [gyms, setGyms] = useState<Row[]>([]);
  const [plans, setPlans] = useState<Row[]>([]);
  const [gymDraft, setGymDraft] = useState<Row | null>(null);
  const [planDraft, setPlanDraft] = useState<Row | null>(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  async function load() {
    const [gymJson, planJson] = await Promise.all([api("/platform/gyms"), api("/platform/plans")]);
    setGyms(gymJson.data);
    setPlans(planJson.data);
  }

  useEffect(() => {
    if (!currentUser()?.is_platform) {
      router.replace("/login");
      return;
    }
    load().catch((caught) => setError(caught.message));
  }, [router]);

  async function saveGym(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      if (gymDraft?.id) {
        await api(`/platform/gyms/${gymDraft.id}`, {
          method: "PATCH",
          body: JSON.stringify({
            name: form.get("name"),
            city: form.get("city"),
            phone: form.get("phone"),
            plan_id: Number(form.get("plan_id")),
            license_ends_at: form.get("license_ends_at") || undefined,
            is_active: form.get("is_active") === "on",
          }),
        });
        setMessage("Gym updated.");
      } else {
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
      }
      setGymDraft(null);
      event.currentTarget.reset();
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save the gym");
    }
  }

  async function removeGym(gym: Row) {
    if (!window.confirm(`Delete ${gym.name} and its members?`)) return;
    setError("");
    try {
      await api(`/platform/gyms/${gym.id}`, { method: "DELETE" });
      setMessage("Gym deleted.");
      if (gymDraft?.id === gym.id) setGymDraft(null);
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the gym");
    }
  }

  async function savePlan(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      await api("/platform/plans", {
        method: "POST",
        body: JSON.stringify({
          id: planDraft?.id,
          name: form.get("name"),
          max_branches: Number(form.get("max_branches")),
          max_members: Number(form.get("max_members")),
          max_staff: Number(form.get("max_staff")),
          monthly_price: Number(form.get("monthly_price") || 0),
          description: form.get("description"),
          is_active: form.get("is_active") === "on",
        }),
      });
      setPlanDraft(null);
      setMessage("Plan saved.");
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save the plan");
    }
  }

  async function removePlan(plan: Row) {
    if (!window.confirm(`Delete the ${plan.name} plan?`)) return;
    try {
      await api(`/platform/plans/${plan.id}`, { method: "DELETE" });
      setMessage("Plan deleted.");
      if (planDraft?.id === plan.id) setPlanDraft(null);
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the plan");
    }
  }

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">Platform</p>
          <h1>Gyms</h1>
        </div>
      </div>
      {error ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <div className="split">
        <section className="panel table-wrap">
          <table>
            <thead><tr><th>Gym</th><th>City</th><th>License</th><th>Status</th><th></th></tr></thead>
            <tbody>
              {gyms.map((gym) => (
                <tr key={gym.id}>
                  <td>{gym.name}</td>
                  <td>{gym.city}</td>
                  <td>{gym.license_ends_at}</td>
                  <td>{gym.license_expired ? "Expired" : "Active"}</td>
                  <td className="row">
                    <button className="btn light" type="button" onClick={() => setGymDraft(gym)}>Edit</button>
                    <button className="btn danger" type="button" onClick={() => removeGym(gym)}>Delete</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
        <form className="panel stack" onSubmit={saveGym} key={gymDraft?.id || "new-gym"}>
          <div className="row"><h2>{gymDraft ? "Edit gym" : "Open a gym"}</h2>{gymDraft ? <button className="btn light" type="button" onClick={() => setGymDraft(null)}>Cancel</button> : null}</div>
          <label>Gym name<input name="name" required defaultValue={gymDraft?.name || emptyGym.name} /></label>
          <label>City<input name="city" defaultValue={gymDraft?.city || ""} /></label>
          <label>Phone<input name="phone" defaultValue={gymDraft?.phone || ""} /></label>
          {gymDraft ? null : <label>Branch<input name="branch_name" placeholder="Main branch" /></label>}
          <label>Plan
            <select name="plan_id" required defaultValue={gymDraft?.plan_id || plans[0]?.id || ""}>
              {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name}</option>)}
            </select>
          </label>
          {gymDraft ? (
            <>
              <label>License ends<input name="license_ends_at" type="date" defaultValue={gymDraft.license_ends_at || ""} /></label>
              <label className="check"><input name="is_active" type="checkbox" defaultChecked={gymDraft.is_active !== false} /> Active</label>
            </>
          ) : (
            <>
              <label>Admin name<input name="admin_name" required /></label>
              <label>Admin email<input name="admin_email" type="email" required /></label>
              <label>Admin password<input name="admin_password" type="password" required minLength={8} /></label>
            </>
          )}
          <button className="btn">{gymDraft ? "Save gym" : "Create gym"}</button>
        </form>
      </div>
      <div className="split" style={{ marginTop: 16 }}>
        <section className="panel table-wrap">
          <h2>Plans</h2>
          <table>
            <thead><tr><th>Plan</th><th>Branches</th><th>Members</th><th>Price</th><th></th></tr></thead>
            <tbody>
              {plans.map((plan) => (
                <tr key={plan.id}>
                  <td>{plan.name}</td>
                  <td>{plan.max_branches}</td>
                  <td>{plan.max_members}</td>
                  <td>{plan.monthly_price}</td>
                  <td className="row">
                    <button className="btn light" type="button" onClick={() => setPlanDraft(plan)}>Edit</button>
                    <button className="btn danger" type="button" onClick={() => removePlan(plan)}>Delete</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
        <form className="panel stack" onSubmit={savePlan} key={planDraft?.id || "new-plan"}>
          <div className="row"><h2>{planDraft ? "Edit plan" : "New plan"}</h2>{planDraft ? <button className="btn light" type="button" onClick={() => setPlanDraft(null)}>Cancel</button> : null}</div>
          <label>Name<input name="name" required defaultValue={planDraft?.name || ""} /></label>
          <label>Branches<input name="max_branches" type="number" min={1} required defaultValue={planDraft?.max_branches || 1} /></label>
          <label>Members<input name="max_members" type="number" min={1} required defaultValue={planDraft?.max_members || 1000} /></label>
          <label>Staff<input name="max_staff" type="number" min={1} required defaultValue={planDraft?.max_staff || 10} /></label>
          <label>Monthly price<input name="monthly_price" type="number" min={0} defaultValue={planDraft?.monthly_price || 0} /></label>
          <label>Description<input name="description" defaultValue={planDraft?.description || ""} /></label>
          <label className="check"><input name="is_active" type="checkbox" defaultChecked={planDraft ? !!planDraft.is_active : true} /> Active</label>
          <button className="btn">Save plan</button>
        </form>
      </div>
    </div>
  );
}
