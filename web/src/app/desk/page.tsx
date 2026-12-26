"use client";

import { useEffect, useState } from "react";
import { api, Row } from "@/lib/api";

const cards = [
  ["active_members", "Active members"],
  ["defaulters", "Defaulters"],
  ["checkins_today", "Check-ins today"],
  ["fees_this_month", "Fees this month"],
  ["visitors_today", "Visitors today"],
  ["pending_requests", "Pending requests"],
  ["frozen_members", "Frozen"],
  ["upcoming_dues", "Dues in 7 days"],
];

export default function DashboardPage() {
  const [data, setData] = useState<Row | null>(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api("/dashboard").then((json) => setData(json.data)).catch((caught) => setError(caught.message));
  }, []);

  return (
    <div>
      <div className="top"><div><p className="muted">Today</p><h1>Desk</h1></div></div>
      {error ? <p className="error">{error}</p> : null}
      <div className="grid">
        {cards.map(([key, label]) => (
          <article key={key} className="card">
            <div className="muted">{label}</div>
            <div className="stat">{data ? data[key] : "…"}</div>
          </article>
        ))}
      </div>
    </div>
  );
}
