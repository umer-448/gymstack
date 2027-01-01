"use client";

import { FormEvent, useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { Modal } from "@/components/Modal";
import { Pager, PageMeta } from "@/components/Pager";
import { RowMenu, MenuItem } from "@/components/RowMenu";
import { askConfirm } from "@/components/ConfirmHost";
import { API_ORIGIN, api, Row } from "@/lib/api";

const titles: Record<string, string> = {
  packages: "Packages",
  fees: "Fees",
  visitors: "Visitors",
  enquiries: "Enquiries",
  requests: "Requests",
  attendance: "Attendance",
  devices: "Devices",
  services: "Services",
  sessions: "Sessions",
  users: "Staff",
  roles: "Roles",
  petty: "Petty cash",
  banks: "Banks",
  reports: "Reports",
  import: "Import",
  settings: "Settings",
  activity: "Activity",
};

const columns: Record<string, string[]> = {
  packages: ["name", "fee", "duration_value", "duration_type", "registration_fee", "freezing_days", "is_active"],
  fees: ["receipt_no", "member_name", "kind", "net_amount", "payment_mode", "paid_at"],
  visitors: ["name", "phone", "visited_on", "visitor_type", "fee", "payment_mode"],
  enquiries: ["name", "phone", "source", "interest", "status", "follow_up_on"],
  requests: ["name", "phone", "type", "amount", "status", "created_at"],
  attendance: ["person_name", "raw_pin", "punched_at", "direction", "source", "device_name"],
  devices: ["name", "serial_number", "status", "last_seen_at", "ip_address", "pending_commands"],
  services: ["name", "type", "is_active", "trainers"],
  sessions: ["member_name", "trainer_name", "service_name", "scheduled_at", "status"],
  users: ["name", "email", "role", "staff_type", "phone", "is_active"],
  roles: ["name", "slug", "description", "permissions"],
  petty: ["spent_on", "user_name", "direction", "category", "amount", "note"],
  banks: ["bank_name", "account_title", "account_number", "is_active"],
  activity: ["created_at", "user_name", "action", "description"],
  import: ["created_at", "source", "status", "summary"],
};

const reports = ["defaulters", "upcoming", "new-members", "check-ins", "sales", "billing", "daily-closing"];
const editPaths = new Set(["packages", "visitors", "enquiries", "devices", "services", "sessions", "users", "roles", "banks"]);
const deletePaths: Record<string, string> = {
  packages: "/packages",
  fees: "/fees",
  visitors: "/visitors",
  enquiries: "/enquiries",
  attendance: "/attendance",
  devices: "/devices",
  services: "/services",
  sessions: "/sessions",
  users: "/users",
  roles: "/roles",
  petty: "/petty",
  banks: "/banks",
};

function text(value: unknown): string {
  if (value == null || value === "") return "—";
  if (typeof value === "boolean") return value ? "Yes" : "No";
  if (typeof value === "number" || typeof value === "string") return String(value);
  if (Array.isArray(value)) {
    return value.map((item) => {
      if (item && typeof item === "object" && "name" in item) return String((item as Row).name);
      return String(item);
    }).join(", ") || "—";
  }
  if (typeof value === "object") {
    const row = value as Row;
    if (row.name) return String(row.name);
    return JSON.stringify(value);
  }
  return String(value);
}

function SimpleTable({ name, rows, actions }: { name: string; rows: Row[]; actions?: (row: Row) => MenuItem[] }) {
  const keys = columns[name] || Object.keys(rows[0] || {}).slice(0, 8);
  if (!rows.length) return <p className="muted">No rows yet.</p>;
  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            {keys.map((key) => <th key={key}>{key.replaceAll("_", " ")}</th>)}
            {actions ? <th className="action">Action</th> : null}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id ?? JSON.stringify(row)}>
              {keys.map((key) => <td key={key}>{text(row[key])}</td>)}
              {actions ? <td className="action"><RowMenu items={actions(row)} /></td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function listPath(path: string, page: number) {
  const [base, query = ""] = path.split("?");
  const params = new URLSearchParams(query);
  params.set("page", String(page));
  params.set("per_page", "15");
  return `${base}?${params.toString()}`;
}

async function optional(path: string): Promise<Row[]> {
  try {
    const join = path.includes("?") ? "&" : "?";
    const json = await api(`${path}${join}per_page=100`);
    return json.data || [];
  } catch {
    return [];
  }
}

export default function SectionPage() {
  const params = useParams<{ name: string }>();
  const name = String(params.name || "");
  const [rows, setRows] = useState<Row[]>([]);
  const [extra, setExtra] = useState<Row | null>(null);
  const [reportData, setReportData] = useState<unknown>(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [tick, setTick] = useState(0);
  const [draft, setDraft] = useState<Row | null>(null);
  const [adding, setAdding] = useState(false);
  const [page, setPage] = useState(1);
  const [meta, setMeta] = useState<PageMeta | null>(null);
  const [trackedName, setTrackedName] = useState(name);
  if (trackedName !== name) {
    setTrackedName(name);
    setPage(1);
    setMeta(null);
  }

  useEffect(() => {
    setError("");
    setMessage("");
    setReportData(null);
    setDraft(null);
    setAdding(false);
  }, [name]);

  useEffect(() => {
    if (!titles[name]) return;
    let cancelled = false;
    (async () => {
      try {
        const loaded = await loadSection(name, page);
        if (!cancelled) {
          setRows(loaded.rows);
          setExtra(loaded.extra);
          setMeta(loaded.meta);
        }
      } catch (caught) {
        if (!cancelled) setError(caught instanceof Error ? caught.message : "Could not load this section");
      }
    })();
    return () => { cancelled = true; };
  }, [name, tick, page]);

  function reload() {
    setTick((value) => value + 1);
  }

  async function send(path: string, body: Row | FormData, method = "POST") {
    setError("");
    setMessage("");
    const payload = body instanceof FormData ? body : JSON.stringify(body);
    const json = await api(path, { method, body: payload });
    setMessage("Saved.");
    setDraft(null);
    setAdding(false);
    reload();
    return json;
  }

  async function remove(id: number) {
    const base = deletePaths[name];
    if (!base || !(await askConfirm("Delete this record?"))) return;
    setError("");
    try {
      await api(`${base}/${id}`, { method: "DELETE" });
      setDraft(null);
      setMessage("Deleted.");
      reload();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Delete failed");
    }
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>, path: string, body: Row, method = "POST") {
    event.preventDefault();
    try {
      await send(path, body, method);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Save failed");
    }
  }

  async function review(id: number, status: string) {
    try {
      await send(`/requests/${id}/review`, { status });
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : "Review failed");
    }
  }

  if (!titles[name]) return <p>This section is not on the desk.</p>;

  const modalNames = new Set(["packages", "fees", "visitors", "enquiries", "attendance", "devices", "services", "sessions", "users", "roles", "petty", "banks", "settings"]);
  const formOpen = modalNames.has(name) && (adding || draft !== null);

  function closeForm() {
    setDraft(null);
    setAdding(false);
  }

  return (
    <div>
      <div className="top">
        <div>
          <p className="muted">Desk</p>
          <h1>{titles[name]}</h1>
        </div>
        {modalNames.has(name) ? (
          <button className="btn" type="button" onClick={() => { setDraft(null); setAdding(true); }}>{name === "settings" ? "Edit branch" : "Add"}</button>
        ) : null}
      </div>
      {error && !formOpen ? <p className="error">{error}</p> : null}
      {message ? <p>{message}</p> : null}
      <div className={name === "reports" || name === "import" ? "stack" : ""}>
        <section className="panel">
          {name === "reports" ? <ReportView data={reportData} /> : name === "settings" ? (
            <div className="stack">
              <h2>{extra?.gym?.name || "Branch settings"}</h2>
              <p>{extra?.gym?.city || "—"} · {extra?.gym?.phone || "No phone"}</p>
              <p className="muted">{extra?.branches?.[0]?.name || "No branch yet"} · Visitor fee {extra?.branches?.[0]?.visitor_fee ?? "—"}</p>
            </div>
          ) : (
            <SimpleTable name={name} rows={rows} actions={hasRowActions(name) ? (row) => {
              const items: MenuItem[] = [];
              if (name === "requests" && row.status === "pending") {
                items.push({ label: "Approve", onClick: () => review(row.id, "approved") });
                items.push({ label: "Reject", onClick: () => review(row.id, "rejected") });
              }
              if (editPaths.has(name)) items.push({ label: "Edit", onClick: () => { setAdding(false); setDraft(row); } });
              if (deletePaths[name]) items.push({ label: "Delete", onClick: () => remove(row.id), danger: true });
              return items;
            } : undefined} />
          )}
          {name !== "settings" ? <Pager meta={meta} onPage={setPage} /> : null}
        </section>
        {name === "reports" || name === "import" ? (
          <SectionForm name={name} extra={extra} draft={draft} clearDraft={closeForm} onSubmit={onSubmit} send={send} setReportData={setReportData} setError={setError} setMessage={setMessage} />
        ) : null}
      </div>
      <Modal open={formOpen} title={draft ? `Edit ${titles[name].toLowerCase()}` : titles[name]} onClose={closeForm}>
        {error ? <p className="error">{error}</p> : null}
        <SectionForm name={name} extra={extra} draft={draft} clearDraft={closeForm} onSubmit={onSubmit} send={send} setReportData={setReportData} setError={setError} setMessage={setMessage} />
      </Modal>
    </div>
  );
}

function hasRowActions(name: string) {
  return name === "requests" || editPaths.has(name) || Boolean(deletePaths[name]);
}

async function loadSection(name: string, page: number): Promise<{ rows: Row[]; extra: Row | null; meta: PageMeta | null }> {
  if (name === "settings") {
    const json = await api("/settings");
    return { rows: [], extra: json.data, meta: null };
  }
  if (name === "roles") {
    const json = await api(listPath("/roles", page));
    return { rows: json.data, extra: { catalog: json.catalog }, meta: json.meta };
  }
  if (name === "reports") return { rows: [], extra: null, meta: null };
  if (name === "fees") {
    const [fees, members] = await Promise.all([api(listPath("/fees", page)), optional("/members")]);
    return { rows: fees.data, extra: { members }, meta: fees.meta };
  }
  if (name === "attendance") {
    const [logs, members] = await Promise.all([api(listPath("/attendance", page)), optional("/members")]);
    return { rows: logs.data, extra: { members }, meta: logs.meta };
  }
  if (name === "sessions") {
    const [sessions, members, users, services] = await Promise.all([
      api(listPath("/sessions", page)),
      optional("/members"),
      optional("/users"),
      optional("/services"),
    ]);
    return { rows: sessions.data, extra: { members, users, services }, meta: sessions.meta };
  }
  if (name === "users" || name === "petty") {
    const [primary, roles, users] = await Promise.all([
      api(listPath(name === "users" ? "/users" : "/petty", page)),
      name === "users" ? optional("/roles") : Promise.resolve([]),
      name === "petty" ? optional("/users") : Promise.resolve([]),
    ]);
    return { rows: primary.data, extra: { roles, users }, meta: primary.meta };
  }
  const json = await api(listPath(`/${name === "import" ? "imports" : name}`, page));
  return { rows: json.data || [], extra: null, meta: json.meta || null };
}

function SectionForm({
  name, extra, draft, clearDraft, onSubmit, send, setReportData, setError, setMessage,
}: {
  name: string;
  extra: Row | null;
  draft: Row | null;
  clearDraft: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>, path: string, body: Row, method?: string) => Promise<void>;
  send: (path: string, body: Row | FormData, method?: string) => Promise<Row>;
  setReportData: (data: unknown) => void;
  setError: (value: string) => void;
  setMessage: (value: string) => void;
}) {
  function withId(body: Row) {
    if (draft?.id) body.id = draft.id;
    return body;
  }
  function title(create: string, edit: string) {
    return <div className="row"><h2>{draft ? edit : create}</h2>{draft ? <button className="btn light" type="button" onClick={clearDraft}>Cancel</button> : null}</div>;
  }
  if (name === "packages") {
    return (
      <form className="panel stack" key={draft?.id || "new-package"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/packages", withId({
          name: form.get("name"),
          duration_type: form.get("duration_type"),
          duration_value: Number(form.get("duration_value")),
          fee: Number(form.get("fee")),
          registration_fee: Number(form.get("registration_fee") || 0),
          freezing_days: Number(form.get("freezing_days") || 0),
          is_active: form.get("is_active") === "on",
          member_limit: draft?.member_limit || undefined,
        }));
      }}>
        {title("New package", "Edit package")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Fee<input name="fee" type="number" min={0} required defaultValue={draft?.fee ?? ""} /></label>
        <label>Registration fee<input name="registration_fee" type="number" min={0} defaultValue={draft?.registration_fee ?? 0} /></label>
        <label>Length<input name="duration_value" type="number" min={1} defaultValue={draft?.duration_value || 1} required /></label>
        <label>Unit
          <select name="duration_type" defaultValue={draft?.duration_type || "months"}>
            <option value="days">Days</option>
            <option value="weeks">Weeks</option>
            <option value="months">Months</option>
          </select>
        </label>
        <label>Freeze days<input name="freezing_days" type="number" min={0} defaultValue={draft?.freezing_days ?? 0} /></label>
        <label className="check"><input name="is_active" type="checkbox" defaultChecked={draft ? !!draft.is_active : true} /> Active</label>
        <button className="btn">Save package</button>
      </form>
    );
  }

  if (name === "fees") {
    const members = extra?.members || [];
    return (
      <form className="panel stack" onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/fees", {
          member_id: Number(form.get("member_id")),
          amount: form.get("amount") ? Number(form.get("amount")) : undefined,
          payment_mode: form.get("payment_mode"),
          period_month: Number(form.get("month")),
          period_year: Number(form.get("year")),
          note: form.get("note"),
        });
      }}>
        <h2>Collect fee</h2>
        <MemberSelect members={members} />
        <label>Amount<input name="amount" type="number" min={0} placeholder="Package fee" /></label>
        <label>Month<input name="month" type="number" min={1} max={12} defaultValue={new Date().getMonth() + 1} /></label>
        <label>Year<input name="year" type="number" defaultValue={new Date().getFullYear()} /></label>
        <PayMode />
        <label>Note<input name="note" /></label>
        <button className="btn">Save fee</button>
      </form>
    );
  }

  if (name === "visitors") {
    return (
      <form className="panel stack" key={draft?.id || "new-visitor"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/visitors", withId({
          name: form.get("name"),
          phone: form.get("phone"),
          visitor_type: form.get("visitor_type") || "Day pass",
          fee: form.get("fee") ? Number(form.get("fee")) : undefined,
          payment_mode: form.get("payment_mode"),
        }));
      }}>
        {title("Walk-in", "Edit visitor")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Phone<input name="phone" defaultValue={draft?.phone || ""} /></label>
        <label>Type<input name="visitor_type" defaultValue={draft?.visitor_type || "Day pass"} /></label>
        <label>Fee<input name="fee" type="number" min={0} defaultValue={draft?.fee ?? ""} /></label>
        <PayMode defaultValue={draft?.payment_mode} />
        <button className="btn">Save visitor</button>
      </form>
    );
  }

  if (name === "enquiries") {
    return (
      <form className="panel stack" key={draft?.id || "new-enquiry"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/enquiries", withId({
          name: form.get("name"),
          phone: form.get("phone"),
          source: form.get("source"),
          interest: form.get("interest"),
          notes: form.get("notes"),
          status: form.get("status"),
        }));
      }}>
        {title("New enquiry", "Edit enquiry")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Phone<input name="phone" defaultValue={draft?.phone || ""} /></label>
        <label>Source<input name="source" placeholder="Walk-in, phone, Instagram" defaultValue={draft?.source || ""} /></label>
        <label>Interest<input name="interest" defaultValue={draft?.interest || ""} /></label>
        <label>Status
          <select name="status" defaultValue={draft?.status || "new"}>
            <option value="new">New</option>
            <option value="contacted">Contacted</option>
            <option value="converted">Converted</option>
            <option value="lost">Lost</option>
          </select>
        </label>
        <label>Notes<textarea name="notes" defaultValue={draft?.notes || ""} /></label>
        <button className="btn">Save enquiry</button>
      </form>
    );
  }

  if (name === "requests") {
    return <aside className="panel"><h2>Approvals</h2><p className="muted">Registration forms and bank-transfer proofs wait here. Approving a fee proof records the payment and extends the due date.</p></aside>;
  }

  if (name === "attendance") {
    const members = extra?.members || [];
    return (
      <form className="panel stack" onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/attendance", {
          member_id: Number(form.get("member_id")),
          direction: form.get("direction"),
        });
      }}>
        <h2>Mark by hand</h2>
        <p className="muted">Door punches arrive from the terminal. Use this when the desk checks someone in without the device.</p>
        <MemberSelect members={members} />
        <label>Direction
          <select name="direction"><option value="in">In</option><option value="out">Out</option></select>
        </label>
        <button className="btn">Save punch</button>
      </form>
    );
  }

  if (name === "devices") {
    return (
      <form className="panel stack" key={draft?.id || "new-device"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/devices", withId({
          name: form.get("name"),
          serial_number: form.get("serial_number"),
          ip_address: form.get("ip_address"),
        }));
      }}>
        {title("Register a terminal", "Edit terminal")}
        <p className="muted">Set the ZKTeco cloud server to {API_ORIGIN}/iclock. The serial here must match the machine. Fingerprints stay on the device.</p>
        <label>Name<input name="name" required placeholder="Front door" defaultValue={draft?.name || ""} /></label>
        <label>Serial<input name="serial_number" required defaultValue={draft?.serial_number || ""} /></label>
        <label>LAN IP<input name="ip_address" placeholder="Optional" defaultValue={draft?.ip_address || ""} /></label>
        <button className="btn">Save device</button>
      </form>
    );
  }

  if (name === "services") {
    return (
      <form className="panel stack" key={draft?.id || "new-service"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/services", withId({ name: form.get("name"), type: form.get("type") || "personal" }));
      }}>
        {title("Training service", "Edit service")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Type<input name="type" defaultValue={draft?.type || "personal"} /></label>
        <button className="btn">Save service</button>
      </form>
    );
  }

  if (name === "sessions") {
    return (
      <form className="panel stack" key={draft?.id || "new-session"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/sessions", withId({
          member_id: Number(form.get("member_id")),
          trainer_id: form.get("trainer_id") ? Number(form.get("trainer_id")) : undefined,
          training_service_id: form.get("training_service_id") ? Number(form.get("training_service_id")) : undefined,
          scheduled_at: form.get("scheduled_at"),
          status: form.get("status"),
          notes: form.get("notes"),
        }));
      }}>
        {title("Book a session", "Edit session")}
        <MemberSelect members={extra?.members || []} defaultValue={draft?.member_id} />
        <label>Trainer
          <select name="trainer_id" defaultValue={draft?.trainer_id || ""}><option value="">Unassigned</option>{(extra?.users || []).map((user: Row) => <option key={user.id} value={user.id}>{user.name}</option>)}</select>
        </label>
        <label>Service
          <select name="training_service_id" defaultValue={draft?.training_service_id || ""}><option value="">None</option>{(extra?.services || []).map((service: Row) => <option key={service.id} value={service.id}>{service.name}</option>)}</select>
        </label>
        <label>When<input name="scheduled_at" type="datetime-local" required defaultValue={String(draft?.scheduled_at || "").slice(0, 16)} /></label>
        <label>Status
          <select name="status" defaultValue={draft?.status || "scheduled"}><option value="scheduled">Scheduled</option><option value="present">Present</option><option value="absent">Absent</option><option value="cancelled">Cancelled</option></select>
        </label>
        <label>Notes<input name="notes" defaultValue={draft?.notes || ""} /></label>
        <button className="btn">Save session</button>
      </form>
    );
  }

  if (name === "users") {
    return (
      <form className="panel stack" key={draft?.id || "new-user"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        const body = withId({
          name: form.get("name"),
          email: form.get("email"),
          phone: form.get("phone"),
          role_id: Number(form.get("role_id")),
          staff_type: form.get("staff_type"),
          card_no: form.get("card_no") || null,
          is_active: form.get("is_active") === "on",
        });
        if (form.get("password")) body.password = form.get("password");
        if (form.get("salary") !== "") body.salary = Number(form.get("salary"));
        if (form.get("gym_share_percent") !== "") body.gym_share_percent = Number(form.get("gym_share_percent"));
        if (form.get("trainer_share_percent") !== "") body.trainer_share_percent = Number(form.get("trainer_share_percent"));
        return onSubmit(event, "/users", body);
      }}>
        {title("New staff", "Edit staff")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Email<input name="email" type="email" required defaultValue={draft?.email || ""} /></label>
        <label>Phone<input name="phone" defaultValue={draft?.phone || ""} /></label>
        <label>Password<input name="password" type="password" minLength={8} required={!draft} /></label>
        <label>Card / RFID<input name="card_no" defaultValue={draft?.card_no || ""} /></label>
        <label>Salary<input name="salary" type="number" min={0} defaultValue={draft?.salary ?? ""} /></label>
        <label>Gym share %<input name="gym_share_percent" type="number" min={0} max={100} defaultValue={draft?.gym_share_percent ?? ""} /></label>
        <label>Trainer share %<input name="trainer_share_percent" type="number" min={0} max={100} defaultValue={draft?.trainer_share_percent ?? ""} /></label>
        <label className="check"><input name="is_active" type="checkbox" defaultChecked={draft ? draft.is_active !== false : true} /> Active</label>
        <label>Role
          <select name="role_id" required defaultValue={draft?.role?.id || ""}>{(extra?.roles || []).map((role: Row) => <option key={role.id} value={role.id}>{role.name}</option>)}</select>
        </label>
        <label>Type
          <select name="staff_type" defaultValue={draft?.staff_type || "operator"}><option value="operator">Operator</option><option value="trainer">Trainer</option><option value="admin">Admin</option></select>
        </label>
        <button className="btn">Save staff</button>
      </form>
    );
  }

  if (name === "roles") {
    const catalog = extra?.catalog || [];
    return (
      <form className="panel stack" key={draft?.id || "new-role"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/roles", withId({
          name: form.get("name"),
          description: form.get("description"),
          sees_all_branches: form.get("sees_all_branches") === "on",
          permissions: form.getAll("permissions"),
        }));
      }}>
        {title("New role", "Edit role")}
        <label>Name<input name="name" required defaultValue={draft?.name || ""} /></label>
        <label>Description<input name="description" defaultValue={draft?.description || ""} /></label>
        <label className="check"><input name="sees_all_branches" type="checkbox" defaultChecked={!!draft?.sees_all_branches} /> All branches</label>
        <div className="stack">
          {catalog.map((item: Row) => (
            <label className="check" key={item.key}><input type="checkbox" name="permissions" value={item.key} defaultChecked={Array.isArray(draft?.permissions) && draft.permissions.includes(item.key)} /> {item.label}</label>
          ))}
        </div>
        <button className="btn">Save role</button>
      </form>
    );
  }

  if (name === "petty") {
    return (
      <form className="panel stack" onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/petty", {
          user_id: Number(form.get("user_id")),
          direction: form.get("direction"),
          category: form.get("category") || "general",
          amount: Number(form.get("amount")),
          note: form.get("note"),
        });
      }}>
        <h2>Petty entry</h2>
        <label>Staff
          <select name="user_id" required>{(extra?.users || []).map((user: Row) => <option key={user.id} value={user.id}>{user.name}</option>)}</select>
        </label>
        <label>Direction
          <select name="direction"><option value="out">Out</option><option value="in">In</option></select>
        </label>
        <label>Category<input name="category" defaultValue="general" /></label>
        <label>Amount<input name="amount" type="number" min={1} required /></label>
        <label>Note<input name="note" /></label>
        <button className="btn">Save entry</button>
      </form>
    );
  }

  if (name === "banks") {
    return (
      <form className="panel stack" key={draft?.id || "new-bank"} onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        return onSubmit(event, "/banks", withId({
          bank_name: form.get("bank_name"),
          account_title: form.get("account_title"),
          account_number: form.get("account_number"),
        }));
      }}>
        {title("Bank account", "Edit account")}
        <p className="muted">Members see these accounts on their payment link. There is no card gateway.</p>
        <label>Bank<input name="bank_name" required defaultValue={draft?.bank_name || ""} /></label>
        <label>Title<input name="account_title" required defaultValue={draft?.account_title || ""} /></label>
        <label>Number<input name="account_number" required defaultValue={draft?.account_number || ""} /></label>
        <button className="btn">Save account</button>
      </form>
    );
  }

  if (name === "reports") {
    return (
      <form className="panel stack" onSubmit={async (event) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const report = String(form.get("report"));
        const params = new URLSearchParams();
        if (form.get("from")) params.set("from", String(form.get("from")));
        if (form.get("to")) params.set("to", String(form.get("to")));
        try {
          const json = await api(`/reports/${report}?${params.toString()}`);
          setReportData(json.data);
          setError("");
        } catch (caught) {
          setError(caught instanceof Error ? caught.message : "Report failed");
        }
      }}>
        <h2>Run a report</h2>
        <label>Report
          <select name="report">{reports.map((report) => <option key={report} value={report}>{report}</option>)}</select>
        </label>
        <label>From<input name="from" type="date" /></label>
        <label>To<input name="to" type="date" /></label>
        <button className="btn">Run</button>
      </form>
    );
  }

  if (name === "import") {
    return (
      <div className="stack">
        <form className="panel stack" onSubmit={async (event) => {
          event.preventDefault();
          const form = new FormData(event.currentTarget);
          const file = form.get("file");
          if (!(file instanceof File) || !file.size) {
            setError("Choose a JSON file.");
            return;
          }
          const body = new FormData();
          body.append("file", file);
          try {
            const json = await send("/imports/json", body);
            const passwords = json.data?.staff_temporary_passwords;
            setMessage(passwords ? `Imported. Temporary staff passwords (shown once): ${JSON.stringify(passwords)}` : "Imported.");
          } catch (caught) {
            setError(caught instanceof Error ? caught.message : "Import failed");
          }
        }}>
          <h2>JSON file</h2>
          <p className="muted">TecGym-shaped export: packages, members, fees, visitors, enquiries. Old staff passwords are discarded.</p>
          <label>File<input name="file" type="file" accept="application/json,.json" required /></label>
          <button className="btn">Import file</button>
        </form>
        <form className="panel stack" onSubmit={async (event) => {
          event.preventDefault();
          const form = new FormData(event.currentTarget);
          try {
            const json = await send("/imports/tecgym", {
              base_url: form.get("base_url"),
              email: form.get("email"),
              password: form.get("password"),
            });
            const passwords = json.data?.staff_temporary_passwords;
            setMessage(passwords ? `Copied. Temporary staff passwords (shown once): ${JSON.stringify(passwords)}` : "Copied.");
          } catch (caught) {
            setError(caught instanceof Error ? caught.message : "Pull failed");
          }
        }}>
          <h2>Read from TecGym</h2>
          <p className="muted">This signs in, then only downloads lists. Do not use it to add or edit anything on the live gym.</p>
          <label>Base URL<input name="base_url" required placeholder="https://tecgym.app" /></label>
          <label>Email<input name="email" type="email" required /></label>
          <label>Password<input name="password" type="password" required /></label>
          <button className="btn light">Copy lists</button>
        </form>
        <form className="panel" onSubmit={async (event) => {
          event.preventDefault();
          try {
            const json = await api("/exports/gym");
            const blob = new Blob([JSON.stringify(json.data, null, 2)], { type: "application/json" });
            const url = URL.createObjectURL(blob);
            const link = document.createElement("a");
            link.href = url;
            link.download = "gymstack-export.json";
            link.click();
            URL.revokeObjectURL(url);
          } catch (caught) {
            setError(caught instanceof Error ? caught.message : "Export failed");
          }
        }}>
          <h2>Export this gym</h2>
          <button className="btn light" type="submit">Download JSON</button>
        </form>
      </div>
    );
  }

  if (name === "settings") {
    const gym = extra?.gym;
    const branch = extra?.branches?.[0];
    if (!gym) return <aside className="panel">Loading settings…</aside>;
    const origin = typeof window === "undefined" ? "" : window.location.origin;
    return (
      <form className="panel stack" onSubmit={(event) => {
        const form = new FormData(event.currentTarget);
        const body: Row = {
          phone: form.get("phone"),
          whatsapp_number: form.get("whatsapp_number"),
          city: form.get("city"),
          address: form.get("address"),
          lock_defaulters: form.get("lock_defaulters") === "on",
          fee_message: form.get("fee_message"),
          welcome_message: form.get("welcome_message"),
          branch_id: branch?.id,
          branch_name: form.get("branch_name"),
          visitor_fee: Number(form.get("visitor_fee") || 0),
          branch_lock_defaulters: form.get("branch_lock_defaulters") === "on",
          invoice_name: form.get("invoice_name"),
          invoice_phone: form.get("invoice_phone"),
          invoice_address: form.get("invoice_address"),
        };
        if (form.get("opens_at")) body.opens_at = form.get("opens_at");
        if (form.get("closes_at")) body.closes_at = form.get("closes_at");
        return onSubmit(event, "/settings", body, "PATCH");
      }}>
        <h2>{gym.name}</h2>
        {branch ? <p className="muted">Join link: {origin}{branch.join_path}</p> : null}
        <label>Phone<input name="phone" defaultValue={gym.phone || ""} /></label>
        <label>WhatsApp<input name="whatsapp_number" defaultValue={gym.whatsapp_number || ""} /></label>
        <label>City<input name="city" defaultValue={gym.city || ""} /></label>
        <label>Address<textarea name="address" defaultValue={gym.address || ""} /></label>
        <label className="check"><input name="lock_defaulters" type="checkbox" defaultChecked={!!gym.lock_defaulters} /> Lock defaulters on the door</label>
        <label>Fee reminder<textarea name="fee_message" defaultValue={gym.settings?.fee_message || ""} /></label>
        <label>Welcome<textarea name="welcome_message" defaultValue={gym.settings?.welcome_message || ""} /></label>
        <h2>Branch</h2>
        <label>Name<input name="branch_name" defaultValue={branch?.name || ""} /></label>
        <label>Visitor fee<input name="visitor_fee" type="number" min={0} defaultValue={branch?.visitor_fee || 0} /></label>
        <label>Opens<input name="opens_at" type="time" defaultValue={String(branch?.opens_at || "").slice(0, 5)} /></label>
        <label>Closes<input name="closes_at" type="time" defaultValue={String(branch?.closes_at || "").slice(0, 5)} /></label>
        <label className="check"><input name="branch_lock_defaulters" type="checkbox" defaultChecked={!!branch?.lock_defaulters} /> This branch locks defaulters</label>
        <label>Invoice name<input name="invoice_name" defaultValue={branch?.invoice_name || ""} /></label>
        <label>Invoice phone<input name="invoice_phone" defaultValue={branch?.invoice_phone || ""} /></label>
        <label>Invoice address<input name="invoice_address" defaultValue={branch?.invoice_address || ""} /></label>
        <button className="btn">Save settings</button>
      </form>
    );
  }

  return null;
}

function MemberSelect({ members, defaultValue }: { members: Row[]; defaultValue?: number }) {
  return (
    <label>Member
      <select name="member_id" required defaultValue={defaultValue || ""}>
        {members.map((member) => <option key={member.id} value={member.id}>{member.membership_no} · {member.name}</option>)}
      </select>
    </label>
  );
}

function PayMode({ defaultValue }: { defaultValue?: string }) {
  return (
    <label>Mode
      <select name="payment_mode" defaultValue={defaultValue || "cash"}>
        <option value="cash">Cash</option>
        <option value="bank">Bank</option>
        <option value="card">Card</option>
        <option value="wallet">Wallet</option>
        <option value="online">Online</option>
      </select>
    </label>
  );
}

function ReportView({ data }: { data: unknown }) {
  if (data == null) return <p className="muted">Pick a report and run it.</p>;
  if (Array.isArray(data)) return <SimpleTable name="reports" rows={data as Row[]} />;
  if (typeof data === "object") {
    const row = data as Row;
    const scalars = Object.entries(row).filter(([, value]) => value == null || typeof value !== "object");
    const byMode = Array.isArray(row.by_mode) ? row.by_mode as Row[] : [];
    return (
      <div className="stack">
        <div className="grid">
          {scalars.map(([key, value]) => (
            <article key={key} className="card"><div className="muted">{key.replaceAll("_", " ")}</div><div className="stat">{text(value)}</div></article>
          ))}
        </div>
        {byMode.length ? <SimpleTable name="reports" rows={byMode} /> : null}
      </div>
    );
  }
  return <p>{text(data)}</p>;
}
