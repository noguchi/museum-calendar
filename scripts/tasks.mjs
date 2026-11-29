import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = fileURLToPath(new URL('../', import.meta.url));
process.chdir(root);
mkdirSync('.cache', { recursive: true });
const environment = { ...process.env, WP_ENV_HOME: path.join(root, '.cache/wp-env') };
const binary = path.join(root, 'node_modules/.bin/wp-env');
const testConfig = '.wp-env.test.json';
const phpImage = 'museum-calendar-php';
const plugin = 'plugins/museum-calendar';
// ルートは開発用（PHPUnit）、プラグインは配布ZIPに入る実行用だけを入れる。
const composerProjects = [
  { name: 'root', directory: '.', install: [] },
  { name: 'plugin', directory: plugin, install: ['--no-dev'] },
];

function run(command, args, extra = {}) {
  const result = spawnSync(command, args, { stdio: 'inherit', env: environment, ...extra });
  if (result.error) throw result.error;
  if (result.status !== 0) throw new Error(`${path.basename(command)} が終了コード ${result.status} で終了しました。`);
}

function dockerReady() {
  const result = spawnSync('docker', ['info'], { stdio: 'ignore' });
  if (result.status !== 0) throw new Error('Dockerに接続できません。Docker Engineが起動していて、sudoなしで `docker info` が通ることを確認してください。');
}

function prepareTestConfig() {
  const config = JSON.parse(readFileSync('.wp-env.json', 'utf8'));
  config.port = 8889;
  // 開発環境と同じ dev/calendar-stub が、Googleへの取得にテスト用のICSを返す。
  config.config.MUSEUM_CALENDAR_STUB_ICS = 'tests/fixtures/museum.ics';
  config.config.MUSEUM_CALENDAR_TEST_FIXTURES = true;
  config.themes = ['./tests/support/override-theme'];
  writeFileSync(testConfig, `${JSON.stringify(config, null, 2)}\n`);
}

function wpEnv(args, test = false) {
  run(binary, [...(test ? ['--config', testConfig] : []), ...args]);
}

function stopEnvironment(test = false) {
  const result = spawnSync(binary, [...(test ? ['--config', testConfig] : []), 'stop'], {
    env: environment, encoding: 'utf8',
  });
  if (result.error) throw result.error;
  const output = `${result.stdout ?? ''}${result.stderr ?? ''}`;
  if (result.status !== 0 && !output.includes('Environment not initialized')) {
    throw new Error(output);
  }
  console.log(output.includes('Environment not initialized') ? '未作成の環境は停止不要です。' : output.trim());
}

let phpImageBuilt = false;

function phpCli(args, { network = false, directory = '.' } = {}) {
  if (!phpImageBuilt) {
    run('docker', ['build', '--quiet', '--tag', phpImage, 'scripts/php'], { stdio: ['ignore', 'ignore', 'inherit'] });
    phpImageBuilt = true;
  }
  // ホストのuid/gidで動かし、Linuxで vendor がrootの所有にならないようにする。
  run('docker', [
    'run', '--rm', ...(network ? [] : ['--network', 'none']),
    '--user', `${process.getuid()}:${process.getgid()}`,
    '--volume', `${path.resolve(root)}:/repo`, '--workdir', path.posix.join('/repo', directory),
    '--env', 'COMPOSER_HOME=/repo/.cache/composer',
    phpImage, ...args,
  ]);
}

function installDependencies() {
  for (const { name, directory, install } of composerProjects) {
    const digest = createHash('sha256')
      .update(readFileSync(path.join(directory, 'composer.json')))
      .update(readFileSync(path.join(directory, 'composer.lock')))
      .digest('hex');
    const record = path.join('.cache/composer-installed', name);
    if (existsSync(path.join(directory, 'vendor/autoload.php')) && existsSync(record) && readFileSync(record, 'utf8') === digest) {
      console.log(`前回の install から変わっていないので省きます: ${path.join(directory, 'composer.lock')}`);
      continue;
    }
    phpCli(['composer', 'install', '--no-interaction', '--prefer-dist', ...install], { network: true, directory });
    mkdirSync(path.dirname(record), { recursive: true });
    writeFileSync(record, digest);
  }
}

function unit(args = []) {
  installDependencies();
  phpCli(['php', 'vendor/bin/phpunit', ...args]);
}

function phpstan(args = []) {
  installDependencies();
  // 既定の128MBではWordPressのスタブを読み切れない。
  phpCli(['php', 'vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G', ...args]);
}

function checkPhp() {
  phpCli(['php', 'scripts/lint.php']);
  phpCli(['composer', 'validate', '--strict']);
  phpCli(['composer', 'validate', '--strict'], { directory: plugin });
  phpstan();
  unit();
}

function integration() {
  // 1つのファイルが失敗しても残りを流し、1回の実行ですべての失敗を出す。
  const failed = ['plugin', 'ics', 'admin'].filter((name) => {
    try {
      wpEnv(['run', 'cli', 'wp', 'eval-file', `/var/www/html/workspace/tests/integration/${name}.php`], true);
      return false;
    } catch (error) {
      console.error(error.message);
      return true;
    }
  });
  if (failed.length > 0) throw new Error(`統合テストが失敗しました: ${failed.map((name) => `${name}.php`).join(', ')}`);
}

function e2e() {
  seed(true);
  run(path.join(root, 'node_modules/.bin/playwright'), ['test']);
}

function checkWp() {
  startTest();
  integration();
  e2e();
}

function seed(test = false) {
  wpEnv(['run', 'cli', 'wp', 'eval-file', '/var/www/html/workspace/scripts/seed.php'], test);
}

function startTest() {
  installDependencies();
  prepareTestConfig();
  wpEnv(['start'], true);
}

const task = process.argv[2];
try {
  dockerReady();
  switch (task) {
    case 'setup':
      installDependencies();
      wpEnv(['start']);
      seed();
      console.log('確認ページ: http://localhost:8888/?pagename=calendar-demo');
      break;
    case 'dev': wpEnv(['start']); break;
    case 'seed': seed(); break;
    case 'site':
      wpEnv(['start']);
      // 実サイトは日本語。開発環境は英語で始まるので切り替える。
      wpEnv(['run', 'cli', 'wp', 'language', 'core', 'install', 'ja', '--activate']);
      wpEnv(['run', 'cli', 'wp', 'eval-file', '/var/www/html/workspace/scripts/site-seed.php']);
      console.log('トップページ: http://localhost:8888/');
      break;
    case 'wp': wpEnv(['run', 'cli', 'wp', ...process.argv.slice(3)]); break;
    case 'stop':
      stopEnvironment();
      prepareTestConfig();
      stopEnvironment(true);
      break;
    case 'unit': unit(process.argv.slice(3)); break;
    case 'phpstan': phpstan(process.argv.slice(3)); break;
    case 'integration': startTest(); integration(); break;
    case 'e2e': startTest(); e2e(); break;
    case 'check:php': checkPhp(); break;
    case 'check:wp': checkWp(); break;
    case 'check':
      // wp-envなしで済むチェックを先に実行し、構文や単体テストの失敗をWordPressの起動前に知らせる。
      checkPhp();
      checkWp();
      break;
    case 'audit':
      // 配布ZIPに入る実行用の依存だけを調べる。脆弱性の情報をPackagistから取得するので、check には含めない。
      phpCli(['composer', 'audit', '--locked', '--no-interaction'], { network: true, directory: plugin });
      break;
    default: throw new Error(`不明なタスクです: ${task}`);
  }
} catch (error) {
  console.error(`\n${error.message}`);
  process.exitCode = 1;
}
