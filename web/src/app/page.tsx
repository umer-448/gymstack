import Link from "next/link";
import { API_ORIGIN } from "@/lib/api";

export default function HomePage() {
  return (
    <main className="hero">
      <p className="muted">GymStack</p>
      <h1 style={{ fontSize: 64, lineHeight: 0.95 }}>The desk for every gym you run.</h1>
      <p>
        Open gyms from the platform, then run members, packages, fees, visitors, trainers, and the door from one portal.
        Fingerprints stay on the ZKTeco terminal. This app only receives the punch.
      </p>
      <div className="row">
        <Link className="btn" href="/login">Sign in</Link>
        <a className="btn light" href={`${API_ORIGIN}/swagger`}>Swagger</a>
      </div>
    </main>
  );
}
