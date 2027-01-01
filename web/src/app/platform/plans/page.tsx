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

export default function PlansPage() {
  const router = useRouter();
  const [plans, setPlans] = useState<Row[]>([]);
  const [meta, setMeta] = useState<PageMeta | null>(null);
  const [page, setPage] = useState(1);
  const [planDraft, setPlanDraft] = useState<Row | "new" | null>(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  async function load(nextPage = page) {
    const json = await api(`/platform/plans?page=${nextPage}&per_page=15`);
    setPlans(json.data);
    setMeta(json.meta);
  }

  useEffect(() => {
    if (!currentUser()?.is_platform) {
      router.replace("/login");
      return;
    }
    load(page).catch((caught) => setError(caught.message));
  }, [router, page]);

  async function savePlan(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      await api("/platform/plans", {
        method: "POST",
        body: JSON.stringify({
          id: planDraft && planDraft !== "new" ? planDraft.id : undefined,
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
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not save the plan");
    }
  }

  async function removePlan(plan: Row) {
    if (!(await askConfirm(`Delete the ${plan.name} plan?`))) return;
    try {
      await api(`/platform/plans/${plan.id}`, { method: "DELETE" });
      setMessage("Plan deleted.");
      await load(page);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the plan");
    }
  }

  const editing = planDraft && planDraft !== "new" ? planDraft : null;

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">Platform</p>
          <h1>Payment plans</h1>
        </div>
        <button className="btn" type="button" onClick={() => setPlanDraft("new")}>Add plan</button>
      </div>
      {error && !planDraft ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <section className="panel table-wrap">
        <table>
          <thead><tr><th>Plan</th><th>Branches</th><th>Members</th><th>Staff</th><th>Monthly</th><th className="action">Action</th></tr></thead>
          <tbody>
            {plans.map((plan) => (
              <tr key={plan.id}>
                <td>{plan.name}</td>
                <td>{plan.max_branches}</td>
                <td>{plan.max_members}</td>
                <td>{plan.max_staff}</td>
                <td>{money(plan.monthly_price)}</td>
                <td className="action">
                  <RowMenu items={[
                    { label: "Edit", onClick: () => setPlanDraft(plan) },
                    { label: "Delete", onClick: () => removePlan(plan), danger: true },
                  ]} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <Pager meta={meta} onPage={setPage} />
      </section>
      <Modal open={planDraft !== null} title={editing ? "Edit plan" : "New plan"} onClose={() => setPlanDraft(null)}>
        {error ? <p className="error">{error}</p> : null}
        <form className="stack" onSubmit={savePlan} key={editing?.id || "new-plan"}>
          <label>Name<input name="name" required defaultValue={editing?.name || ""} /></label>
          <label>Branches<input name="max_branches" type="number" min={1} required defaultValue={editing?.max_branches || 1} /></label>
          <label>Members<input name="max_members" type="number" min={1} required defaultValue={editing?.max_members || 1000} /></label>
          <label>Staff<input name="max_staff" type="number" min={1} required defaultValue={editing?.max_staff || 10} /></label>
          <label>Monthly price<input name="monthly_price" type="number" min={0} defaultValue={editing?.monthly_price || 0} /></label>
          <label>Description<input name="description" defaultValue={editing?.description || ""} /></label>
          <label className="check"><input name="is_active" type="checkbox" defaultChecked={editing ? !!editing.is_active : true} /> Active</label>
          <button className="btn">Save plan</button>
        </form>
      </Modal>
    </div>
  );
}
