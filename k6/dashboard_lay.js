import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';

const VUS = parseInt(__ENV.VUS || '10');
const HOST = (__ENV.HOST || '').replace(/\/$/, '');
const SCRIPT_NAME = (__ENV.LOADTEST_SCRIPT || 'dashboard_lay').replace(/\.js$/, '');

// Created by `make loadtest-seed`
const users = new SharedArray('users', () =>
  JSON.parse(open(__ENV.USERS_FILE || '../loadtest-data/users.json')),
);

// One account allows only one live session, so every VU needs its own account.
if (VUS > users.length) {
  throw new Error(`VUS=${VUS} but only ${users.length} seeded users - seed more`);
}

export const options = {
  noCookiesReset: true,
  insecureSkipTLSVerify: __ENV.INSECURE === 'true',
  scenarios: {
    lay_dashboard: {
      executor: 'ramping-vus',
      // The stages the test runs through in serial. Note __ENV.HOLD excludes ramp up and ramp down.
      stages: [
        { duration: '30s', target: VUS },
        { duration: __ENV.HOLD || '5m', target: VUS },
        { duration: '30s', target: 0 },
      ],
    },
  },
  // Define load test threshold expectations below:
  thresholds: {
    // Less than 1% of checks (logged in, dashboard 200, pagination rendered) can fail
    checks: ['rate>0.99'],
    // Less than 1% of HTTP requests can fail at the network level or return 4xx/5xx
    http_req_failed: ['rate<0.01'],
    // 95% of lay dashboard page loads must complete in under 2 seconds
    'http_req_duration{name:lay dashboard}': ['p(95)<2000'],
  },
};

// Each VU has its own cookie jar and module state, so login once per VU.
let loggedIn = false;

// Signs in through mock One Login relying on email subject working as sub.
function login() {
  // __VU is a global injected by k6 referencing the VU ID number
  const user = users[__VU - 1];

  const page = http.get(`${HOST}/auth/onelogin`, { tags: { name: 'start sign in' } });

  if (!check(page, { 'sign in page loaded': (r) => r.status === 200 && r.body })) {
    console.error(`VU ${__VU} could not load sign in: status=${page.status} error=${page.error}`);
    loggedIn = false;
    return;
  }

  const res = page.submitForm({
    formSelector: 'form',
    fields: { subject: 'email', email: user.email },
    params: { tags: { name: 'mock one login' } },
  });

  loggedIn = check(res, {
    'logged in': (r) => r.status === 200 && r.url.endsWith('/user/dashboard'),
  });

  if (!loggedIn) {
    console.error(`VU ${__VU} login failed: status=${res.status} url=${res.url}`);
  }
}

// The test script that runs
export default function () {
  if (!loggedIn) {
    login();
    if (!loggedIn) {
      sleep(5);
      return;
    }
  }

  const res = http.get(`${HOST}/user/dashboard`, { tags: { name: 'lay dashboard' }, redirects: 0 });

  const ok = check(res, { 'dashboard 200': (r) => r.status === 200 });

  // The dashboard only shows a pager beyond one page (10 LPAs), so only test for its presence if > 10 LPAs.
  if (ok && users[__VU - 1].lpaCount > 10) {
    check(res, { 'pagination rendered': (r) => r.body.includes('pager-items') });
  }

  // Only a non-200 means the session is gone. Logging in again with a live session signs the user out.
  if (!ok) {
    loggedIn = false;
  }

  sleep(Math.random() * 4 + 1);
}

// custom summary handler so we can include the host the test was run against. Can be expanded with other data as needed.
// See https://grafana.com/docs/k6/latest/results-output/end-of-test/custom-summary/#syntax
export function handleSummary(data) {
  data.host = HOST;

  return {
    [`/results/${SCRIPT_NAME}-${VUS}vu.json`]: JSON.stringify(data),
  };
}
