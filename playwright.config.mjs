import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/e2e',
  // テストは同じWordPressとログインアカウントを使うため、並列に流さない。
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: 'list',
  // スマホの幅は、幅を確かめるテストの中でビューポートを切り替えて確かめる。
  use: { ...devices['Desktop Chrome'], baseURL: 'http://localhost:8889', trace: 'retain-on-failure' },
});
