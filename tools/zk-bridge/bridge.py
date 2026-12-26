#!/usr/bin/env python3
"""Forward ZKTeco ATTLOG lines to a GymStack server.

Fingerprints stay on the terminal. This script only posts punch lines.
It does not import pyzk. A desktop poller can print the same lines into stdin.

Each line is: PIN<TAB>YYYY-MM-DD HH:MM:SS<TAB>status
Status 0 is in. Status 1 is out.

The serial must already be registered under Desk → Devices.

Example:
  python3 bridge.py --serial ZK-NORTHSIDE-01 --file punches.txt
"""

import argparse
import sys
import urllib.parse
import urllib.request


def main() -> int:
    parser = argparse.ArgumentParser(description="Post ATTLOG lines to GymStack /iclock/cdata")
    parser.add_argument("--serial", required=True, help="Device serial registered in GymStack")
    parser.add_argument("--url", default="http://127.0.0.1:8088", help="GymStack API origin")
    parser.add_argument("--file", help="Text file of ATTLOG lines. Reads stdin when omitted.")
    args = parser.parse_args()

    raw = open(args.file, encoding="utf-8").read() if args.file else sys.stdin.read()
    lines = [line.strip() for line in raw.splitlines() if line.strip() and not line.strip().startswith("#")]
    if not lines:
        print("No punch lines.", file=sys.stderr)
        return 1

    endpoint = args.url.rstrip("/") + "/iclock/cdata?SN=" + urllib.parse.quote(args.serial) + "&table=ATTLOG"
    request = urllib.request.Request(endpoint, data="\n".join(lines).encode(), method="POST")
    request.add_header("Content-Type", "text/plain")
    with urllib.request.urlopen(request, timeout=20) as response:
        print(response.read().decode().strip())
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
