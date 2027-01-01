"use client";

import Link from "next/link";
import { FormEvent, useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Modal } from "@/components/Modal";
import { Pager, PageMeta } from "@/components/Pager";
import { RowMenu } from "@/components/RowMenu";
import { askConfirm } from "@/components/ConfirmHost";
import { api, Row } from "@/lib/api";

export default function MembersPage() {
  const router = useRouter();
  const [rows, setRows] = useState<Row[]>([]);
  const [packages, setPackages] = useState<Row[]>([]);
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [meta, setMeta] = useState<PageMeta | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async (nextQuery = query, nextStatus = status, nextPage = page) => {
    const params = new URLSearchParams();
    if (nextQuery) params.set("q", nextQuery);
    if (nextStatus) params.set("status", nextStatus);
    params.set("page", String(nextPage));
    params.set("per_page", "15");
    const json = await api(`/members?${params.toString()}`);
    setRows(json.data);
    setMeta(json.meta);
  }, [query, status, page]);

  useEffect(() => {
    let cancelled = false;
    load().catch((caught) => { if (!cancelled) setError(caught.message); });
    api("/packages?per_page=100").then((json) => { if (!cancelled) setPackages(json.data); }).catch(() => undefined);
    return () => { cancelled = true; };
  }, [load]);

  async function createMember(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    try {
      await api("/members", {
        method: "POST",
        body: JSON.stringify({
          name: form.get("name"),
          phone: form.get("phone"),
          gender: form.get("gender"),
          package_id: Number(form.get("package_id")),
          collect_fee: form.get("collect_fee") === "on",
          payment_mode: "cash",
        }),
      });
      setOpen(false);
      setError("");
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not add member");
    }
  }

  async function removeMember(member: Row) {
    if (!(await askConfirm(`Delete ${member.name}?`))) return;
    try {
      await api(`/members/${member.id}`, { method: "DELETE" });
      await load();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Could not delete the member");
    }
  }

  return (
    <div>
      <div className="top">
        <div><p className="muted">People</p><h1>Members</h1></div>
        <div className="row">
          <form className="row" onSubmit={(event) => { event.preventDefault(); setPage(1); load(query, status, 1).catch((caught) => setError(caught.message)); }}>
            <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Name, phone, number" />
            <select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); load(query, event.target.value, 1).catch(() => undefined); }}>
              <option value="">All statuses</option>
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="frozen">Frozen</option>
            </select>
            <button className="btn light">Search</button>
          </form>
          <button className="btn" type="button" onClick={() => setOpen(true)}>Add member</button>
        </div>
      </div>
      {error && !open ? <p className="error">{error}</p> : null}
      <section className="panel table-wrap">
        <table>
          <thead><tr><th>No</th><th>Name</th><th>Phone</th><th>Package</th><th>Due</th><th>Door</th><th className="action">Action</th></tr></thead>
          <tbody>
            {rows.map((member) => (
              <tr key={member.id}>
                <td><Link href={`/desk/members/${member.id}`}>{member.membership_no}</Link></td>
                <td>{member.name}</td>
                <td>{member.phone}</td>
                <td>{member.package?.name}</td>
                <td>{member.due_date} {member.is_defaulter ? <span className="pill bad">Due</span> : null}</td>
                <td>{member.is_locked ? <span className="pill bad">Locked</span> : <span className="pill good">Open</span>}</td>
                <td className="action">
                  <RowMenu items={[
                    { label: "Open", onClick: () => router.push(`/desk/members/${member.id}`) },
                    { label: "Delete", onClick: () => removeMember(member), danger: true },
                  ]} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <Pager meta={meta} onPage={(next) => { setPage(next); load(query, status, next).catch((caught) => setError(caught.message)); }} />
      </section>
      <Modal open={open} title="New member" onClose={() => setOpen(false)}>
        {error ? <p className="error">{error}</p> : null}
        <form className="stack" onSubmit={createMember}>
          <label>Name<input name="name" required /></label>
          <label>Phone<input name="phone" required /></label>
          <label>Gender
            <select name="gender"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select>
          </label>
          <label>Package
            <select name="package_id" required>
              {packages.map((item) => <option key={item.id} value={item.id}>{item.name} · Rs {item.fee}</option>)}
            </select>
          </label>
          <label className="check"><input name="collect_fee" type="checkbox" /> Collect the first fee now</label>
          <button className="btn">Register</button>
        </form>
      </Modal>
    </div>
  );
}
