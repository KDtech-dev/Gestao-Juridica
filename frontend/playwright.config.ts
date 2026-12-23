import { defineConfig, devices } from "@playwright/test";

const siteUrl = "http://127.0.0.1:3010";

export default defineConfig({
  testDir: "./e2e",
  timeout: 20_000,
  expect: { timeout: 5_000 },
  workers: 1,
  forbidOnly: Boolean(process.env.CI),
  retries: 0,
  reporter: [["list"]],
  use: {
    ...devices["Desktop Chrome"],
    baseURL: siteUrl,
    locale: "pt-BR",
    timezoneId: "America/Sao_Paulo",
    trace: "retain-on-failure",
  },
  webServer: [
    {
      command: "bash e2e/servidor-api.sh",
      url: "http://127.0.0.1:8000/up",
      gracefulShutdown: { signal: "SIGTERM", timeout: 5_000 },
      reuseExistingServer: false,
      timeout: 30_000,
    },
    {
      command: "node node_modules/next/dist/bin/next start -p 3010 -H 127.0.0.1",
      url: `${siteUrl}/login`,
      reuseExistingServer: false,
      timeout: 30_000,
    },
  ],
});
