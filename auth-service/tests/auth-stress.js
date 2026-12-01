import http from 'k6/http';
import { check } from 'k6';

const BASE = __ENV.BASE || 'http://localhost:8001';

export const options = {
  stages: [
    { duration: '15s', target: 10 },
    { duration: '30s', target: 30 },
    { duration: '30s', target: 60 },
    { duration: '15s', target: 0 },
  ],
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

export default function () {
  const l = http.post(`${BASE}/api/login`,
    JSON.stringify({ email: 'tes@a.com', password: 'password123' }),
    { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } });
  check(l, {
    'login 200': (r) => r.status === 200,
    'login 401': (r) => r.status === 401,
    'login 429': (r) => r.status === 429,
    'login 5xx': (r) => r.status >= 500,
    'login timeout/0': (r) => r.status === 0,
  });
  if (l.status === 200) {
    const m = http.get(`${BASE}/api/me`,
      { headers: { Authorization: `Bearer ${l.json('token')}`, Accept: 'application/json' } });
    check(m, { 'me 200': (r) => r.status === 200 });
  }
}
