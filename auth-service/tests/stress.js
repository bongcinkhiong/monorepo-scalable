import http from 'k6/http';
import { check } from 'k6';

const HOST = __ENV.HOST || 'localhost';

export const options = {
  scenarios: {
    tulis: {
      executor: 'ramping-vus', exec: 'tulis',
      stages: [
        { duration: '20s', target: 20 },
        { duration: '40s', target: 50 },
        { duration: '20s', target: 0 },
      ],
    },
    baca: { executor: 'constant-vus', vus: 5, duration: '80s', exec: 'baca' },
  },
};

export function setup() {
  const r = http.post(`http://${HOST}:8001/api/login`,
    JSON.stringify({ email: 'tes@a.com', password: 'password123' }),
    { headers: { 'Content-Type': 'application/json' } });
  return { token: r.json('token') };
}

export function tulis(d) {
  const r = http.post(`http://${HOST}:8002/api/poems`,
    { title: 'tes', body: 'isi' },
    { headers: { Authorization: `Bearer ${d.token}`, Accept: 'application/json' } });
  check(r, { '201 atau 503 (terkontrol)': (x) => x.status === 201 || x.status === 503 });
}

export function baca() {
  const r = http.get(`http://${HOST}:8002/api/poems`);
  check(r, { 'GET 200': (x) => x.status === 200 });
}
