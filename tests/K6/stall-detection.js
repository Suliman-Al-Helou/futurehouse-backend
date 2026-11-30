import http from "k6/http";
import { check, sleep } from "k6";

export const options = {
  vus: Number(__ENV.VUS || 2),
  duration: "15s",
  thresholds: {
    http_req_duration: ["p(95)<500"], // Catch N+1 / slow queries
    http_req_failed: ["rate<0.01"],
  },
};

const BASE_URL = __ENV.BASE_URL || "http://127.0.0.1:8000";
const TOKEN = __ENV.INSTRUCTOR_TOKEN || "";
const COURSE_ID = __ENV.COURSE_ID || "1";

export default function () {
  const res = http.get(
    `${BASE_URL}/api/instructor/courses/${COURSE_ID}/analytics/stall-detection?per_page=20`,
    {
      headers: {
        Authorization: `Bearer ${TOKEN}`,
        Accept: "application/json",
      },
    },
  );

  check(res, {
    "status is 200": (r) => r.status === 200,
    "payload has summary, students, lessons": (r) => {
      const body = r.json();
      return body && body.summary && body.students && body.lessons;
    },
  });

  sleep(1);
}
