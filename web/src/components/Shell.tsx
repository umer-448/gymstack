"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { clearSession, currentUser, Row } from "@/lib/api";

const links = [
  ["Dashboard", "/desk"],
  ["Members", "/desk/members"],
  ["Packages", "/desk/go/packages"],
  ["Fees", "/desk/go/fees"],
  ["Visitors", "/desk/go/visitors"],
  ["Enquiries", "/desk/go/enquiries"],
  ["Requests", "/desk/go/requests"],
  ["Attendance", "/desk/go/attendance"],
  ["Devices", "/desk/go/devices"],
  ["Services", "/desk/go/services"],
  ["Sessions", "/desk/go/sessions"],
  ["Staff", "/desk/go/users"],
  ["Roles", "/desk/go/roles"],
  ["Petty cash", "/desk/go/petty"],
  ["Banks", "/desk/go/banks"],
  ["Reports", "/desk/go/reports"],
  ["Import", "/desk/go/import"],
  ["Settings", "/desk/go/settings"],
  ["Activity", "/desk/go/activity"],
];

export function Shell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [user, setUser] = useState<Row | null>(null);

  useEffect(() => {
    const saved = currentUser();
    if (!saved) {
      router.replace("/login");
      return;
    }
    setUser(saved);
  }, [router]);

  if (!user) return <main className="main">Loading desk…</main>;

  return (
    <div className="shell">
      <aside className="side">
        <div>
          <div className="brand">Gym<span>Stack</span></div>
          <div className="muted">{user.gym?.name || "Platform"}</div>
        </div>
        <nav className="nav">
          {user.is_platform ? <Link href="/platform">Gyms</Link> : null}
          {links.map(([label, href]) => (
            <Link key={href} href={href} className={pathname === href ? "active" : ""}>{label}</Link>
          ))}
          <button onClick={() => { clearSession(); router.push("/login"); }}>Sign out</button>
        </nav>
      </aside>
      <main className="main">{children}</main>
    </div>
  );
}
