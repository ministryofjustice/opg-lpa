import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';

const VUS = parseInt(__ENV.VUS || '10');
const HOST = (__ENV.HOST || '').replace(/\/$/, '');

const users = new SharedArray('users', () =>
  JSON.parse(open(__ENV.USERS_FILE || '../loadtest-data/lay_users.json')),
);

// One account allows only one live session, so every VU needs its own account.
if (VUS > users.length) {
  throw new Error(`VUS=${VUS} but only ${users.length} seeded users - seed more`);
}

export const options = {
  insecureSkipTLSVerify: __ENV.INSECURE === 'true',
  scenarios: {
    lay_dashboard: {
      executor: 'ramping-vus',
      stages: [
        { duration: '30s', target: VUS },
        { duration: __ENV.HOLD || '5m', target: VUS },
        { duration: '30s', target: 0 },
      ],
    },
  },
  thresholds: {
    checks: ['rate>0.99'],
    http_req_failed: ['rate<0.01'],
    'http_req_duration{name:lay dashboard}': ['p(95)<2000'],
  },
};

// Each VU has its own cookie jar and module state, so login once per VU.
let loggedIn = false;

function login() {
  const creds = users[__VU - 1];
  const page = http.get(`${HOST}/login`, { tags: { name: 'login page' } });
  const csrf = page.html().find('input[name=__csrf]').first().attr('value');
  const res = http.post(
    `${HOST}/login`,
    { __csrf: csrf, email: creds.email, password: creds.password },
    { redirects: 0, tags: { name: 'login submit' } },
  );
  loggedIn = check(res, {
    'logged in': (r) => r.status === 302 && r.headers['Location'] !== '/login',
  });
}

export default function () {
  if (!loggedIn) {
    login();
    if (!loggedIn) {
      sleep(5);
      return;
    }
  }

  const res = http.get(`${HOST}/user/dashboard`, { tags: { name: 'lay dashboard' } });
  check(res, {
    'dashboard 200': (r) => r.status === 200,
    'pagination rendered': (r) => r.body.includes('pager-items'),
  });

  sleep(Math.random() * 4 + 1);
}
