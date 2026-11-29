import { test, expect, devices } from '@playwright/test';

// ブラウザーテストは設定を保存しない。保存は tests/integration/admin.php が設定画面の入口に送って確かめる。
const logIn = async (page) => {
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('password');
  await page.locator('#wp-submit').click();
  await expect(page).toHaveURL(/\/wp-admin\//);
};

const noHorizontalScroll = async (page) => {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
  expect(overflow, 'ページが横に溢れない').toBe(false);
};

// 画面の幅と溢れを確かめるテストは、同じチェックをパソコンとスマホの幅で繰り返す。
const widths = [
  { name: 'desktop', viewport: devices['Desktop Chrome'].viewport },
  { name: 'mobile', viewport: devices['Pixel 7'].viewport },
];
const atEachWidth = async (page, run) => {
  for (const { name, viewport } of widths) {
    await test.step(name, async () => {
      await page.setViewportSize(viewport);
      await run(name);
    });
  }
};

// 計算後の色を sRGB のバイト値で得る。ブラウザーがどの色空間で書き出しても同じ値で比べられる。
const srgb = (target, property) => target.evaluate((element, property) => {
  const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  context.fillStyle = getComputedStyle(element)[property];
  context.fillRect(0, 0, 1, 1);
  return [...context.getImageData(0, 0, 1, 1).data.slice(0, 3)];
}, property);
const near = (actual, expected) => expect(actual.every((value, index) => Math.abs(value - expected[index]) <= 3), `${actual} は ${expected} に近い`).toBe(true);

test('calendar renders events, styles and navigates between months', async ({ page }, testInfo) => {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await atEachWidth(page, async (width) => {
    await page.goto('/?pagename=calendar-demo&museum_month=2026-11');
    const calendar = page.locator('.museum-calendar');
    await expect(calendar.locator('caption')).toHaveText('2026年11月');
    await expect(calendar.getByText('日時変更ガイド', { exact: true })).toBeVisible();
    await expect(calendar.getByText('終日展示', { exact: true })).toHaveCount(3);
    await expect(calendar.getByText(/実際の開館情報ではありません/)).toHaveCount(0);
    await expect(calendar.locator('li[data-title="説明付きの催し"]')).toHaveText('説明付きの催し13:00–14:00');
    const concert = calendar.getByRole('link', { name: '説明付きの催し', exact: true });
    await expect(concert).toHaveAttribute('href', 'https://example.com/concert');
    await expect(concert).toHaveCSS('text-decoration-line', 'underline');
    await expect(calendar.locator('li[data-title="日時変更ガイド"] a')).toHaveCount(0);
    await expect(calendar.getByText(/午後の演奏会|受付で名前|非公開の会議室/)).toHaveCount(0);
    await expect(calendar.locator('table')).toHaveCSS('table-layout', 'fixed');
    await calendar.getByRole('link', { name: '12月 »', exact: true }).click();
    await expect(calendar.locator('caption')).toHaveText('2026年12月');
    await expect(calendar.getByText('翌月の予定', { exact: true })).toBeVisible();
    await calendar.getByRole('link', { name: '« 11月', exact: true }).click();
    await expect(calendar.locator('caption')).toHaveText('2026年11月');
    await noHorizontalScroll(page);
    await page.screenshot({ path: testInfo.outputPath(`calendar-${width}.png`), fullPage: true });
  });
  expect(errors).toEqual([]);
});

test('calendar marks and colors events by the default kinds table', async ({ page }) => {
  await page.goto('/?pagename=calendar-demo&museum_month=2026-11');
  const calendar = page.locator('.museum-calendar');
  await expect(calendar.locator('li[data-title="ガイドツアー開催日"]')).toHaveAttribute('data-kind', 'tour');
  await expect(calendar.locator('li[data-title="日時変更ガイド"]')).toHaveAttribute('data-kind', 'other');
  // 既定の表はガイドツアーに色を付ける。表にない予定は、種類の色を導入する前と同じ色のまま。
  const tour = calendar.locator('li[data-title="ガイドツアー開催日"]').first();
  await expect(tour).toHaveAttribute('style', '--museum-calendar-kind-color: #e3f2fd');
  await expect(tour).toHaveCSS('background-color', 'rgb(227, 242, 253)');
  const other = calendar.locator('li[data-title="日時変更ガイド"]').first();
  await expect(other).not.toHaveAttribute('style');
  await expect(other).toHaveCSS('background-color', 'rgb(244, 241, 235)');
  await expect(other).toHaveCSS('border-left-color', 'rgb(99, 84, 64)');
  await expect(other).toHaveCSS('color', 'rgb(41, 37, 31)');
  await expect(calendar.getByRole('link', { name: '説明付きの催し', exact: true })).toHaveCSS('color', 'rgb(99, 84, 64)');
});

// 表の行の色がそのまま style 属性に出ることは統合テストが確かめる。ここでは設定を保存せず、属性を書き換えて、CSSが色から枠と文字の色を決めることを確かめる。
test('calendar derives the accent and text colors from a kind color', async ({ page }) => {
  await page.goto('/?pagename=calendar-demo&museum_month=2026-11');
  const kindColor = (locator, color) => locator.evaluate((element, color) => element.setAttribute('style', `--museum-calendar-kind-color: ${color}`), color);
  const dark = page.locator('.museum-calendar li[data-title="ガイドツアー開催日"]').first();
  await kindColor(dark, '#1f3a93');
  await expect(dark).toHaveCSS('background-color', 'rgb(31, 58, 147)');
  near(await srgb(dark, 'borderLeftColor'), [11, 29, 117]);
  expect(await srgb(dark, 'color')).toEqual([255, 255, 255]);
  const linked = page.locator('.museum-calendar li[data-title="説明付きの催し"]').first();
  await kindColor(linked, '#2f6f4f');
  expect(await srgb(linked.locator('a'), 'color')).toEqual([255, 255, 255]);
  const plain = page.locator('.museum-calendar li[data-title="日時変更ガイド"]').first();
  await expect(plain).not.toHaveAttribute('style');
  await expect(plain).toHaveCSS('background-color', 'rgb(244, 241, 235)');
  await expect(plain).toHaveCSS('border-left-color', 'rgb(99, 84, 64)');
  await expect(plain).toHaveCSS('color', 'rgb(41, 37, 31)');
  // テーマが設定した変数は表の色より優先し、文字の色は実際に表示する背景色に合わせる。
  await page.addStyleTag({ content: '.museum-calendar li[data-kind="tour"] { --museum-calendar-event-background: rgb(250, 250, 250); --museum-calendar-event-accent: rgb(4, 5, 6); }' });
  await expect(dark).toHaveCSS('background-color', 'rgb(250, 250, 250)');
  await expect(dark).toHaveCSS('border-left-color', 'rgb(4, 5, 6)');
  expect(await srgb(dark, 'color')).toEqual([0, 0, 0]);

  // 色のない行の開館状況は、種類の色を導入する前と同じ色になる。
  await page.goto('/?pagename=calendar-today&museum_fixture_today=open');
  const status = page.locator('.museum-calendar-today__status').first();
  await status.evaluate((element) => element.removeAttribute('style'));
  await expect(status).toHaveCSS('background-color', 'rgb(244, 241, 235)');
  await expect(status).toHaveCSS('border-left-color', 'rgb(99, 84, 64)');
  await expect(status).toHaveCSS('color', 'rgb(41, 37, 31)');
});

// 開館日の行の種類が open であることには頼る。
test('today shows only the date and the opening status', async ({ page }, testInfo) => {
  await atEachWidth(page, async (width) => {
    await page.goto('/?pagename=calendar-today&museum_fixture_today=open');
    const [japanese, english] = [page.locator('.museum-calendar-today').nth(0), page.locator('.museum-calendar-today').nth(1)];
    const status = japanese.locator('.museum-calendar-today__status');
    await expect(japanese.locator('.museum-calendar-today__date + .museum-calendar-today__status')).toBeVisible();
    await expect(page.locator('.museum-calendar-today ul, .museum-calendar-today li')).toHaveCount(0);
    await expect(page.locator('.museum-calendar-today').filter({ hasText: /ガイドツアー|Guided Tour/ })).toHaveCount(0);
    await expect(status).toHaveCSS('display', 'flex');
    await page.screenshot({ path: testInfo.outputPath(`today-open-${width}.png`), fullPage: true });

    await page.goto('/?pagename=calendar-today&museum_fixture_today=none');
    await expect(page.locator('.museum-calendar-today__status')).toHaveCount(0);
    await expect(japanese.locator('.museum-calendar-today__empty')).toHaveText('本日の開館情報はありません。');
    await expect(english.locator('.museum-calendar-today__empty')).toHaveText('No opening information today.');
    await expect(page.locator('.museum-calendar-today').filter({ hasText: /ガイドツアー|Guided Tour/ })).toHaveCount(0);
    await expect(page.locator('.museum-calendar-today ul, .museum-calendar-today li')).toHaveCount(0);
    await noHorizontalScroll(page);
  });
});

test('today labels and colors the opening status by the default kinds table', async ({ page }) => {
  await page.goto('/?pagename=calendar-today&museum_fixture_today=open');
  const [japanese, english] = [page.locator('.museum-calendar-today').nth(0), page.locator('.museum-calendar-today').nth(1)];
  const status = japanese.locator('.museum-calendar-today__status');
  await expect(status).toHaveAttribute('data-kind', 'open');
  await expect(status.locator('strong')).toHaveText('開館日');
  await expect(status.locator('span')).toHaveText('10:30–16:30');
  await expect(japanese.locator('.museum-calendar-today__empty')).toHaveCount(0);
  await expect(status).toHaveAttribute('style', '--museum-calendar-kind-color: #ffebee');
  await expect(status).toHaveCSS('background-color', 'rgb(255, 235, 238)');
  await expect(english.locator('.museum-calendar-today__status strong')).toHaveText('OPEN');

  await page.goto('/?pagename=calendar-today&museum_fixture_today=closed');
  await expect(japanese.locator('.museum-calendar-today__status')).toHaveAttribute('data-kind', 'closed');
  await expect(japanese.locator('.museum-calendar-today__status')).toHaveText('休館日');
  await expect(english.locator('.museum-calendar-today__status')).toHaveText('CLOSED');
  await expect(page.locator('.museum-calendar-today__status span')).toHaveCount(0);
  await expect(page.locator('.museum-calendar-today li, .museum-calendar-today__empty')).toHaveCount(0);
});

test('settings page fits the screen and syncs the color pickers without saving anything', async ({ page }, testInfo) => {
  const posts = [];
  page.on('request', (request) => request.method() === 'POST' && request.url().includes('/wp-admin/') && posts.push(request.url()));
  await logIn(page);
  await atEachWidth(page, async (width) => {
    await page.goto('/wp-admin/options-general.php?page=museum-calendar');
    await expect(page.getByRole('heading', { name: 'Museum Calendar', exact: true })).toBeVisible();
    await expect(page.locator('#museum-calendar-connection')).toHaveText(/^登録状況：/);
    await expect(page.getByRole('heading', { name: '予定の種類と英語での表示', exact: true })).toBeVisible();
    await noHorizontalScroll(page);
    await page.screenshot({ path: testInfo.outputPath(`settings-${width}.png`), fullPage: true });
  });

  // 色の選択で選んだ色は文字の入力欄に入り、文字の入力欄に入力した色は色の選択に反映される。保存はしない。
  const field = (row, column) => page.getByLabel(`${row}行目の${column}`, { exact: true });
  const picker = (row) => field(row, '色を選ぶ');
  await picker(4).fill('#1f3a93');
  await expect(field(4, '色')).toHaveValue('#1f3a93');
  await expect(picker(4)).not.toHaveAttribute('data-empty');
  await field(1, '色').fill('');
  await expect(picker(1)).toHaveAttribute('data-empty', '');
  await expect(picker(10)).toHaveAttribute('data-empty', '');
  await field(10, '色').fill(' #2F6F4F ');
  await expect(picker(10)).toHaveValue('#2f6f4f');
  await expect(picker(10)).not.toHaveAttribute('data-empty');
  await field(10, '色').fill('red');
  await expect(picker(10), '色でない文字は色の選択を変えない').toHaveValue('#2f6f4f');
  expect(posts, '設定を保存しない').toEqual([]);
});

const monthFromNow = (offset) => {
  const [year, month] = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tokyo', year: 'numeric', month: '2-digit' }).format(new Date()).split('-').map(Number);
  const first = new Date(Date.UTC(year, month - 1 + offset, 1));
  const name = `${first.getUTCMonth() + 1}月`;
  return { key: first.toISOString().slice(0, 7), name, caption: `${first.getUTCFullYear()}年${name}` };
};

test('visitors can move forward up to the month after next', async ({ page }) => {
  await page.goto('/?pagename=calendar-demo');
  const calendar = page.locator('.museum-calendar');
  await expect(calendar.locator('caption')).toHaveText(monthFromNow(0).caption);
  for (const offset of [1, 2]) {
    await calendar.getByRole('link', { name: `${monthFromNow(offset).name} »`, exact: true }).click();
    await expect(calendar.locator('caption')).toHaveText(monthFromNow(offset).caption);
  }
  await expect(calendar.getByRole('link', { name: /»$/ })).toHaveCount(0);
  await expect(calendar.getByRole('link', { name: `« ${monthFromNow(1).name}`, exact: true })).toBeVisible();
  await page.goto(`/?pagename=calendar-demo&museum_month=${monthFromNow(3).key}`);
  await expect(page.getByText('この月の予定はまだ表示できません。', { exact: true })).toBeVisible();
  await expect(page.locator('.museum-calendar table')).toHaveCount(0);
});

test('invalid months are rejected', async ({ page }) => {
  await page.goto('/?pagename=calendar-demo&museum_month=2026-13');
  await expect(page.getByText('年月の指定が正しくありません。')).toBeVisible();
  await expect(page.locator('.museum-calendar table')).toHaveCount(0);
});
