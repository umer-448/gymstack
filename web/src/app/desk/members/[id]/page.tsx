"use client";

import { FormEvent, useCallback, useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { Modal } from "@/components/Modal";
import { RowMenu } from "@/components/RowMenu";
import { askConfirm } from "@/components/ConfirmHost";
import { api, Row } from "@/lib/api";

export default function MemberDetailPage() {
  const params = useParams<{ id: string }>();
  const router = useRouter();
  const [member, setMember] = useState<Row | null>(null);
  const [editing, setEditing] = useState(false);
  const [collecting, setCollecting] = useState(false);
  const [packages, setPackages] = useState<Row[]>([]);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    const json = await api(`/members/${params.id}`);
    setMember(json.data);
  }, [params.id]);

  useEffect(() => {
    load().catch((caught) => setError(caught.message));
    api("/packages?per_page=100").then((json) => setPackages(json.data)).catch(() => undefined);
  }, [load]);

  async function action(path: string, body?: Row) {
    setError("");
    try {
      await api(path, { method: "POST", body: body ? JSON.stringify(body) : undefined });
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Action failed");
    }
  }

  async function collect(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setError("");
    try {
      await api("/fees", {
        method: "POST",
        body: JSON.stringify({
          member_id: Number(params.id),
          package_id: member?.package?.id,
          amount: form.get("amount") ? Number(form.get("amount")) : undefined,
          payment_mode: form.get("payment_mode"),
          note: form.get("note"),
          period_month: Number(form.get("month")),
          period_year: Number(form.get("year")),
        }),
      });
      setCollecting(false);
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Action failed");
    }
  }

  if (!member) return <p>{error || "Loading member…"}</p>;

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">{member.membership_no}</p>
          <h1>{member.name}</h1>
          {member.photo_url ? <img className="logo" src={member.photo_url} alt="" /> : null}
        </div>
        <div className="row">
          <span className={member.is_locked ? "pill bad" : "pill good"}>{member.is_locked ? "Door locked" : "Door open"}</span>
          <span className="pill">{member.status}</span>
          <span className="pill">{member.is_synced ? "Synced" : "Not on device"}</span>
          <button className="btn" type="button" onClick={() => setCollecting(true)}>Collect fee</button>
          <button className="btn light" type="button" onClick={() => setEditing(true)}>Edit</button>
        </div>
      </div>
      {error && !editing && !collecting ? <p className="error">{error}</p> : null}
      <div className="split">
        <section className="panel">
          <p>Phone {member.phone} · Due {member.due_date || "—"} · Package {member.package?.name || "—"}</p>
          <p>Fingerprint {member.bio_fingerprint ? "enrolled on device" : "not enrolled"} · Face {member.bio_face ? "yes" : "no"}</p>
          {member.whatsapp_fee_url ? <p><a href={member.whatsapp_fee_url} target="_blank">Send fee reminder on WhatsApp</a></p> : null}
          <h2>Fees</h2>
          <table>
            <thead><tr><th>Receipt</th><th>Kind</th><th>Amount</th><th>Mode</th><th className="action">Action</th></tr></thead>
            <tbody>
              {(member.fees || []).map((fee: Row) => (
                <tr key={fee.id}>
                  <td>{fee.receipt_no}</td>
                  <td>{fee.kind}</td>
                  <td>{fee.net_amount}</td>
                  <td>{fee.payment_mode}</td>
                  <td className="action">
                    <RowMenu items={[{ label: "Delete", danger: true, onClick: async () => {
                      if (!(await askConfirm(`Delete receipt ${fee.receipt_no}? The due date stays as it is.`))) return;
                      try {
                        await api(`/fees/${fee.id}`, { method: "DELETE" });
                        await load();
                      } catch (caught) {
                        setError(caught instanceof Error ? caught.message : "Could not delete the fee");
                      }
                    } }]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <h2>Recent punches</h2>
          <table>
            <tbody>
              {(member.attendance || []).map((row: Row) => (
                <tr key={row.id}><td>{row.punched_at}</td><td>{row.direction}</td><td>{row.source}</td></tr>
              ))}
            </tbody>
          </table>
        </section>
        <div className="panel row">
          <button className="btn light" onClick={() => action(`/members/${member.id}/activate`)}>Activate</button>
          <button className="btn light" onClick={() => action(`/members/${member.id}/deactivate`)}>Deactivate</button>
          <button className="btn light" onClick={() => action(`/members/${member.id}/freeze`, { days: 15 })}>Freeze 15 days</button>
          <button className="btn light" onClick={() => action(`/members/${member.id}/unfreeze`)}>Unfreeze</button>
          <button className="btn danger" onClick={async () => {
            if (!(await askConfirm(`Delete ${member.name}?`))) return;
            try {
              await api(`/members/${member.id}`, { method: "DELETE" });
              router.push("/desk/members");
            } catch (caught) {
              setError(caught instanceof Error ? caught.message : "Could not delete the member");
            }
          }}>Delete</button>
        </div>
      </div>
      <Modal open={collecting} title="Collect fee" onClose={() => setCollecting(false)}>
        {error ? <p className="error">{error}</p> : null}
        <form className="stack" onSubmit={collect}>
          <label>Amount<input name="amount" type="number" placeholder={String(member.package?.fee || member.monthly_fee)} /></label>
          <label>Month<input name="month" type="number" min={1} max={12} defaultValue={new Date().getMonth() + 1} /></label>
          <label>Year<input name="year" type="number" defaultValue={new Date().getFullYear()} /></label>
          <label>Mode
            <select name="payment_mode"><option value="cash">Cash</option><option value="bank">Bank</option><option value="online">Online</option></select>
          </label>
          <label>Note<input name="note" /></label>
          <button className="btn">Save fee</button>
        </form>
      </Modal>
      <Modal open={editing} title="Edit member" onClose={() => setEditing(false)}>
        {error ? <p className="error">{error}</p> : null}
        <form className="stack" onSubmit={async (event) => {
          event.preventDefault();
          const form = new FormData(event.currentTarget);
          setError("");
          try {
            const body = new FormData();
            body.set("name", String(form.get("name") || ""));
            body.set("phone", String(form.get("phone") || ""));
            body.set("gender", String(form.get("gender") || ""));
            body.set("notes", String(form.get("notes") || ""));
            body.set("card_no", String(form.get("card_no") || ""));
            if (form.get("due_date")) body.set("due_date", String(form.get("due_date")));
            if (form.get("package_id")) body.set("package_id", String(form.get("package_id")));
            const photo = form.get("photo");
            if (photo instanceof File && photo.size > 0) body.set("photo", photo);
            await api(`/members/${member.id}`, { method: "POST", body });
            setEditing(false);
            await load();
          } catch (caught) {
            setError(caught instanceof Error ? caught.message : "Could not save the member");
          }
        }}>
          <label>Name<input name="name" required defaultValue={member.name} /></label>
          <label>Phone<input name="phone" required defaultValue={member.phone || ""} /></label>
          <label>Gender
            <select name="gender" defaultValue={member.gender || "male"}>
              <option value="male">Male</option>
              <option value="female">Female</option>
              <option value="other">Other</option>
            </select>
          </label>
          <label>Package
            <select name="package_id" defaultValue={member.package?.id || ""}>
              <option value="">Keep current</option>
              {packages.map((item) => <option key={item.id} value={item.id}>{item.name} · Rs {item.fee}</option>)}
            </select>
          </label>
          <label>Card / RFID<input name="card_no" defaultValue={member.card_no || ""} /></label>
          <label>Next due date<input name="due_date" type="date" defaultValue={member.due_date || ""} /></label>
          <label>Photo<input name="photo" type="file" accept="image/*" /></label>
          <label>Notes<textarea name="notes" defaultValue={member.notes || ""} /></label>
          <button className="btn">Save member</button>
        </form>
      </Modal>
    </div>
  );
}
