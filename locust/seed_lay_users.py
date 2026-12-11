"""Seeds lay users, each with 51 LPAs (page size 50 + 1), via the front-app cypress fixture endpoint.

Requires CYPRESS_FIXTURES_ENABLED=true on the target front-app. Writes credentials to a JSON file
read by both the locust and k6 dashboard tests.

    python seed_lay_users.py --host https://<env> --users 100 --lpas 51
    python seed_lay_users.py --host https://<env> --delete
"""

import argparse
import json
import os
import ssl
import urllib.request
from concurrent.futures import ThreadPoolExecutor

DEFAULT_OUT = os.path.join(
    os.path.dirname(__file__), "..", "loadtest-data", "lay_users.json"
)


def call(host, method, entity, body, ctx):
    req = urllib.request.Request(
        f"{host}/testing/cypress-fixture/{entity}",
        data=json.dumps(body).encode(),
        method=method,
        headers={"Content-Type": "application/json"},
    )
    with urllib.request.urlopen(req, context=ctx, timeout=600) as resp:
        raw = resp.read()
        return json.loads(raw) if raw else None


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--host", required=True)
    p.add_argument("--users", type=int, default=100)
    p.add_argument("--lpas", type=int, default=51)
    p.add_argument("--workers", type=int, default=5)
    p.add_argument("--out", default=DEFAULT_OUT)
    p.add_argument("--delete", action="store_true", help="delete users listed in --out")
    p.add_argument("--insecure", action="store_true")
    args = p.parse_args()

    ctx = ssl._create_unverified_context() if args.insecure else None
    host = args.host.rstrip("/")

    if args.delete:
        with open(args.out) as f:
            users = json.load(f)
        with ThreadPoolExecutor(args.workers) as ex:
            list(
                ex.map(
                    lambda u: call(host, "DELETE", "user", {"email": u["email"]}, ctx),
                    users,
                )
            )
        os.remove(args.out)
        print(f"Deleted {len(users)} users")
        return

    def create(i):
        r = call(
            host, "POST", "user", {"lpaCount": args.lpas, "name": f"Load Test {i}"}, ctx
        )
        print(f"created {r['email']} with {len(r['lpaIds'])} LPAs")
        return {"email": r["email"], "password": r["password"]}

    with ThreadPoolExecutor(args.workers) as ex:
        users = list(ex.map(create, range(args.users)))

    os.makedirs(os.path.dirname(os.path.abspath(args.out)), exist_ok=True)
    with open(args.out, "w") as f:
        json.dump(users, f, indent=2)
    print(f"Wrote {len(users)} users to {args.out}")


if __name__ == "__main__":
    main()
