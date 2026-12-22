// Creates One Login-linked fixture users (with LPAs) through the front-app fixture endpoint.
//
// Usage: node k6/seed_users.mjs [--host URL] [--users N] [--lpas N] [--batch N] [--out FILE] [--insecure]
import { mkdir, writeFile } from 'node:fs/promises';
import { dirname } from 'node:path';
import { parseArgs } from 'node:util';

const { values: opts } = parseArgs({
  options: {
    host: { type: 'string', default: 'https://localhost:7002' },
    users: { type: 'string', default: '10' },
    lpas: { type: 'string', default: '0' },
    batch: { type: 'string', default: '10' },
    out: { type: 'string', default: 'loadtest-data/lay_users.json' },
    insecure: { type: 'boolean', default: false },
  },
});

const total = Number(opts.users);
const lpaCount = Number(opts.lpas);
const batchSize = Number(opts.batch);

// running against localhost uses a self-signed cert, so we need insecure here
if (opts.insecure) {
  process.env.NODE_TLS_REJECT_UNAUTHORIZED = '0';
}

const users = [];

for (let remaining = total; remaining > 0; ) {
  const count = Math.min(remaining, batchSize);
  console.log(`Creating ${count} users with ${lpaCount} LPAs each (${remaining} remaining)`);

  const res = await fetch(`${opts.host}/testing/cypress-fixture/users`, {
    method: 'POST',
    body: JSON.stringify({ count, lpaCount }),
  });

  if (!res.ok) {
    console.error(`Seeding failed: ${res.status} ${await res.text()}`);
    process.exit(1);
  }

  users.push(...(await res.json()).users);
  remaining -= count;
}

await mkdir(dirname(opts.out), { recursive: true });
await writeFile(opts.out, JSON.stringify(users, null, 2));
console.log(`Wrote ${users.length} users to ${opts.out}`);
