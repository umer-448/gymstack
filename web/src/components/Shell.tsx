"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { ConfirmHost } from "@/components/ConfirmHost";
import { clearSession, currentUser, Row } from "@/lib/api";

type Item = [string, string];

const deskGroups: { label: string; items: Item[] }[] = [
  { label: "Desk", items: [["Dashboard", "/desk"]] },
  { label: "Members", items: [["Members", "/desk/members"], ["Visitors", "/desk/go/visitors"], ["Enquiries", "/desk/go/enquiries"], ["Requests", "/desk/go/requests"]] },
  { label: "Money", items: [["Packages", "/desk/go/packages"], ["Fees", "/desk/go/fees"], ["Petty cash", "/desk/go/petty"], ["Banks", "/desk/go/banks"], ["Reports", "/desk/go/reports"]] },
  { label: "Training", items: [["Services", "/desk/go/services"], ["Sessions", "/desk/go/sessions"]] },
  { label: "Door", items: [["Attendance", "/desk/go/attendance"], ["Devices", "/desk/go/devices"]] },
  { label: "Settings", items: [["Branch", "/desk/go/settings"], ["Staff", "/desk/go/users"], ["Roles", "/desk/go/roles"], ["Import", "/desk/go/import"], ["Activity", "/desk/go/activity"], ["Profile", "/account"]] },
];

const platformGroups: { label: string; items: Item[] }[] = [
  { label: "Platform", items: [["Gyms", "/platform"], ["Payment plans", "/platform/plans"], ["Profile", "/account"]] },
];

function matches(href: string, pathname: string) {
  if (href === "/desk" || href === "/platform") return pathname === href;
  return pathname === href || pathname.startsWith(`${href}/`);
}

export function Shell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [user, setUser] = useState<Row | null>(null);
  const [open, setOpen] = useState(false);
  const [opened, setOpened] = useState<Record<string, boolean>>({});

  useEffect(() => {
    const saved = currentUser();
    if (!saved) {
      router.replace("/login");
      return;
    }
    setUser(saved);
    const stored = localStorage.getItem("gymstack_nav");
    const narrow = window.matchMedia("(max-width: 900px)").matches;
    setOpen(stored ? stored === "open" : !narrow);
  }, [router]);

  useEffect(() => {
    function refresh() {
      setUser(currentUser());
    }
    window.addEventListener("gymstack-user", refresh);
    return () => window.removeEventListener("gymstack-user", refresh);
  }, []);

  function toggleNav() {
    setOpen((value) => {
      const next = !value;
      localStorage.setItem("gymstack_nav", next ? "open" : "closed");
      return next;
    });
  }

  if (!user) return <main className="main">Loading…</main>;

  const groups = user.is_platform ? platformGroups : deskGroups;

  return (
    <div className={open ? "shell open" : "shell closed"}>
      <button className="backdrop" type="button" aria-label="Close menu" onClick={toggleNav} />
      <aside className="side">
        <div className="side-head">
          <div className="row" style={{ alignItems: "center" }}>
            {user.gym?.logo_url ? <img className="logo" src={user.gym.logo_url} alt="" /> : null}
            <div>
              <div className="brand">Gym<span>Stack</span></div>
              <div className="muted">{user.gym?.name || "Platform"}</div>
            </div>
          </div>
          <button className="icon" type="button" onClick={toggleNav} aria-label="Close menu">×</button>
        </div>
        <nav className="nav">
          {groups.map((group) => {
            const active = group.items.some(([, href]) => matches(href, pathname));
            const shown = opened[group.label] ?? (active || group.items.length === 1);
            return (
              <div key={group.label}>
                {group.items.length > 1 ? (
                  <button className="nav-label" type="button" onClick={() => setOpened((value) => ({ ...value, [group.label]: !shown }))}>
                    <span>{group.label}</span>
                    <span className={shown ? "chevron open" : "chevron"} aria-hidden="true">
                      <svg viewBox="0 0 20 20" width="16" height="16" focusable="false">
                        <path d="M5 7.5 L10 12.5 L15 7.5" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
                      </svg>
                    </span>
                  </button>
                ) : null}
                {shown ? (
                  <div className={group.items.length > 1 ? "sub" : ""}>
                    {group.items.map(([label, href]) => (
                      <Link key={href} href={href} className={matches(href, pathname) ? "active" : ""} onClick={() => {
                        if (window.matchMedia("(max-width: 900px)").matches) {
                          setOpen(false);
                          localStorage.setItem("gymstack_nav", "closed");
                        }
                      }}>{label}</Link>
                    ))}
                  </div>
                ) : null}
              </div>
            );
          })}
          <button onClick={() => { clearSession(); router.push("/login"); }}>Sign out</button>
        </nav>
      </aside>
      <main className="main">
        <div className="bar">
          <button className="btn light" type="button" onClick={toggleNav}>{open ? "Hide menu" : "Menu"}</button>
          <Link href="/account">{user.name}</Link>
        </div>
        {children}
        <ConfirmHost />
      </main>
    </div>
  );
}
