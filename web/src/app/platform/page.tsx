"use client";

import { FormEvent, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Modal } from "@/components/Modal";
import { Pager, PageMeta } from "@/components/Pager";
import { RowMenu } from "@/components/RowMenu";
import { askConfirm } from "@/components/ConfirmHost";
import { api, currentUser, Row } from "@/lib/api";

function money(value: unknown) {
  return `Rs ${Number(value || 0).toLocaleString("en-PK")}`;
}

export default function PlatformPage() {
  const router = useRouter();
  const [overview, setOverview] = useState<Row | null>(null);
  const [plans, setPlans] = useState<Row[]>([]);
  const [page, setPage] = useState(1);
  const [gymMode, setGymMode] = useState<null | "new" | number>(null);
  const [detail, setDetail] = useState<Row | null>(null);
  const [branchGym, setBranchGym] = useState<number | null>(null);
  const [branchDetail, setBranchDetail] = useState<Row | null>(null);
  const [branchDraft, setBranchDraft] = useState<Row | null>(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  async function load(nextPage = page) {
    const [moneyJson, planJson] = await Promise.all([
      api(`/platform/overview?page=${nextPage}&per_page=15`),
      api("/platform/plans?per_page=100"),
    ]);
    setOverview(moneyJson.data);
    setPlans(planJson.data);
  }

  async function openGym(id: number) {
    const json = await api(`/platform/gyms/${id}`);
    setDetail(json.data);
    setGymMode(id);
  }

  async function openBranches(id: number) {
    const json = await api(`/platform/gyms/${id}`);
    setBranchDetail(json.data);
    setBranchDraft(null);
    setBranchGym(id);
  }

  useEffect(() => {
    if (!currentUser()?.is_platform) {
      router.replace("/login");
      return;
    }
    load(page).catch((caught) => setError(caught.message));
  }, [router, page]);

  function closeGym() {
    setGymMode(null);
    setDetail(null);
  }

  async function saveGym(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const body = new FormData(form);
    const active = form.elements.namedItem("is_active");
    const paid = form.elements.namedItem("mark_paid");
    body.set("is_active", active instanceof HTMLInputElement && active.checked ? "1" : "0");
    body.set("mark_paid", paid instanceof HTMLInputElement && paid.checked ? "1" : "0");
    if (!String(body.get("admin_password") || "")) body.delete("admin_password");
    if (!String(body.get("license_ends_at") || "")) body.delete("license_ends_at");
    const logo = body.get("logo");
    if (!(logo instanceof File) || logo.size === 0) body.delete("logo");
    setError("");
    try {
      if (gymMode === "new") {
        await api("/platform/gyms", { method: "POST", body });
        setMessage("Gym opened. The admin can sign in now.");
        closeGym();
      } else if (typeof gymMode === "number") {
        await api(`/platform/gyms/${gymMode}`, { method: "POST", body });
        setMessage("Gym updated.");
        closeGym();
      }
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save the gym");
    }
  }

  async function removeGym(gym: Row) {
    if (!(await askConfirm(`Delete ${gym.name} and its members, staff, and fees?`))) return;
    setError("");
    try {
      await api(`/platform/gyms/${gym.id}`, { method: "DELETE" });
      setMessage("Gym deleted.");
      if (gymMode === gym.id) closeGym();
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the gym");
    }
  }

  async function toggleGym(gym: Row) {
    setError("");
    try {
      await api(`/platform/gyms/${gym.id}`, {
        method: "PATCH",
        body: JSON.stringify({ is_active: !gym.is_active }),
      });
      setMessage(gym.is_active ? `${gym.name} is inactive. Its staff cannot sign in.` : `${gym.name} is active again.`);
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not change the gym");
    }
  }

  async function saveBranch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (branchGym == null) return;
    const form = new FormData(event.currentTarget);
    const id = form.get("branch_id");
    const payload = {
      name: form.get("branch_name"),
      phone: form.get("branch_phone"),
      address: form.get("branch_address"),
      visitor_fee: form.get("visitor_fee") ? Number(form.get("visitor_fee")) : 0,
      is_active: form.get("branch_active") === "on",
    };
    setError("");
    try {
      if (id) {
        await api(`/platform/gyms/${branchGym}/branches/${id}`, { method: "PATCH", body: JSON.stringify(payload) });
      } else {
        await api(`/platform/gyms/${branchGym}/branches`, { method: "POST", body: JSON.stringify(payload) });
      }
      setBranchDraft(null);
      setMessage("Branch saved.");
      await openBranches(branchGym);
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save the branch");
    }
  }

  async function removeBranch(branch: Row) {
    if (branchGym == null) return;
    if (!(await askConfirm(`Delete the ${branch.name} branch?`))) return;
    try {
      await api(`/platform/gyms/${branchGym}/branches/${branch.id}`, { method: "DELETE" });
      setMessage("Branch deleted.");
      await openBranches(branchGym);
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the branch");
    }
  }

  const rows: Row[] = overview?.rows || [];
  const gym = detail?.gym;
  const admin = detail?.admin;
  const meta = (overview?.meta || null) as PageMeta | null;

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">Platform</p>
          <h1>Gyms</h1>
        </div>
        <button className="btn" type="button" onClick={() => { setDetail(null); setGymMode("new"); }}>Add gym</button>
      </div>
      {error && gymMode == null && branchGym == null ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <div className="grid">
        <article className="card"><div className="muted">Gyms</div><div className="stat">{overview?.gyms ?? "—"}</div></article>
        <article className="card"><div className="muted">Active</div><div className="stat">{overview?.active_gyms ?? "—"}</div></article>
        <article className="card"><div className="muted">Fees this month</div><div className="stat">{overview ? money(overview.fees_this_month) : "—"}</div></article>
        <article className="card"><div className="muted">Still due</div><div className="stat">{overview ? money(overview.outstanding) : "—"}</div></article>
      </div>
      <section className="panel table-wrap" style={{ marginTop: 16 }}>
        <table>
          <thead>
            <tr>
              <th>Gym</th><th>Plan</th><th>Branches</th><th>Members</th><th>Collected</th><th>Due</th><th>Visitors</th><th>License</th><th>Status</th><th className="action">Action</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id}>
                <td>
                  <div className="row" style={{ alignItems: "center" }}>
                    {row.logo_url ? <img className="logo tiny" src={row.logo_url} alt="" /> : null}
                    <div>{row.name}<div className="muted">{row.city || "—"}</div></div>
                  </div>
                </td>
                <td>{row.plan || "—"}<div className="muted">{money(row.plan_price)} / mo</div></td>
                <td>{row.branches}</td>
                <td>{row.members}{row.defaulters ? <div className="muted">{row.defaulters} defaulters</div> : null}</td>
                <td>{money(row.fees_this_month)}</td>
                <td>{money(row.outstanding)}</td>
                <td>{money(row.visitor_fees_this_month)}</td>
                <td>{row.license_ends_at || "—"}</td>
                <td>{row.is_active ? <span className="pill good">Active</span> : <span className="pill bad">Inactive</span>}</td>
                <td className="action">
                  <RowMenu items={[
                    { label: "Edit", onClick: () => openGym(row.id).catch((caught) => setError(caught.message)) },
                    { label: "Add branch", onClick: () => openBranches(row.id).catch((caught) => setError(caught.message)) },
                    { label: row.is_active ? "Deactivate" : "Activate", onClick: () => toggleGym(row) },
                    { label: "Delete", onClick: () => removeGym(row), danger: true },
                  ]} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <Pager meta={meta} onPage={setPage} />
      </section>

      <Modal open={gymMode !== null} title={gymMode === "new" ? "Add gym" : "Edit gym"} onClose={closeGym}>
        {error ? <p className="error">{error}</p> : null}
        <form className="stack" onSubmit={saveGym} key={gymMode === "new" ? "new-gym" : `gym-${gym?.id || gymMode}`}>
          <label>Gym name<input name="name" required defaultValue={gym?.name || ""} /></label>
          <label>City<input name="city" defaultValue={gym?.city || ""} /></label>
          <label>Phone<input name="phone" defaultValue={gym?.phone || ""} /></label>
          <label>Address<input name="address" defaultValue={gym?.address || ""} /></label>
          {gymMode === "new" ? <label>First branch<input name="branch_name" placeholder="Main branch" /></label> : null}
          <label>Plan
            <select name="plan_id" required defaultValue={gym?.plan_id || plans[0]?.id || ""}>
              {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name} · {money(plan.monthly_price)}</option>)}
            </select>
          </label>
          {gymMode === "new" ? null : <label>License ends<input name="license_ends_at" type="date" defaultValue={gym?.license_ends_at || ""} /></label>}
          <label>Logo<input name="logo" type="file" accept="image/*" /></label>
          {gym?.logo_url ? <img className="logo" src={gym.logo_url} alt="" /> : null}
          <label className="check"><input name="is_active" type="checkbox" defaultChecked={gym ? gym.is_active !== false : true} /> Active. An inactive gym cannot sign in.</label>
          <label className="check"><input name="mark_paid" type="checkbox" defaultChecked={gymMode === "new"} /> Mark this license period paid</label>
          <h2>Gym admin</h2>
          <label>Name<input name="admin_name" required defaultValue={admin?.name || ""} /></label>
          <label>Email<input name="admin_email" type="email" required defaultValue={admin?.email || ""} /></label>
          <label>Phone<input name="admin_phone" defaultValue={admin?.phone || ""} /></label>
          <label>Password<input name="admin_password" type="password" minLength={8} required={gymMode === "new"} placeholder={gymMode === "new" ? "" : "Leave blank to keep the current password"} /></label>
          <button className="btn">{gymMode === "new" ? "Create gym" : "Save gym"}</button>
        </form>
      </Modal>

      <Modal open={branchGym !== null} title={`Branches · ${branchDetail?.gym?.name || ""}`} onClose={() => { setBranchGym(null); setBranchDetail(null); setBranchDraft(null); }}>
        {error ? <p className="error">{error}</p> : null}
        <div className="table-wrap">
          <table>
            <thead><tr><th>Branch</th><th>Code</th><th>Status</th><th className="action">Action</th></tr></thead>
            <tbody>
              {(branchDetail?.branches || []).map((branch: Row) => (
                <tr key={branch.id}>
                  <td>{branch.name}</td>
                  <td>{branch.code}</td>
                  <td>{branch.is_active ? "Active" : "Inactive"}</td>
                  <td className="action">
                    <RowMenu items={[
                      { label: "Edit", onClick: () => setBranchDraft(branch) },
                      { label: "Delete", onClick: () => removeBranch(branch), danger: true },
                    ]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <form className="stack" onSubmit={saveBranch} key={branchDraft?.id || "new-branch"} style={{ marginTop: 12 }}>
          {branchDraft ? <input type="hidden" name="branch_id" value={branchDraft.id} /> : null}
          <h2>{branchDraft ? "Edit branch" : "Add a branch"}</h2>
          <label>Name<input name="branch_name" required defaultValue={branchDraft?.name || ""} /></label>
          <label>Phone<input name="branch_phone" defaultValue={branchDraft?.phone || ""} /></label>
          <label>Address<input name="branch_address" defaultValue={branchDraft?.address || ""} /></label>
          <label>Visitor fee<input name="visitor_fee" type="number" min={0} defaultValue={branchDraft?.visitor_fee ?? 0} /></label>
          <label className="check"><input name="branch_active" type="checkbox" defaultChecked={branchDraft ? branchDraft.is_active !== false : true} /> Active</label>
          <div className="row">
            <button className="btn">{branchDraft ? "Save branch" : "Add branch"}</button>
            {branchDraft ? <button className="btn light" type="button" onClick={() => setBranchDraft(null)}>Cancel</button> : null}
          </div>
        </form>
      </Modal>
    </div>
  );
}
