import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "GymStack",
  description: "Multi-gym desk for members, fees, and door attendance.",
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
