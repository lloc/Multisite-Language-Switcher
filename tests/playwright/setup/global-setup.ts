import { execSync } from 'node:child_process';
import { request } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import * as path from 'node:path';
import * as fs from 'node:fs';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8889';
const ARTIFACTS_DIR = path.join(__dirname, '..', 'artifacts');
const STORAGE_STATE_DIR =
  process.env.STORAGE_STATE_DIR ?? path.join(ARTIFACTS_DIR, 'storage-states');
const SEED_FILE = path.join(ARTIFACTS_DIR, 'seed.json');

type Subsite = { slug: '' | 'de' | 'it'; title: string; wplang: string };

const SUBSITES: ReadonlyArray<Subsite> = [
  { slug: '', title: 'Root Site', wplang: '' },
  { slug: 'de', title: 'German Site', wplang: 'de_DE' },
  { slug: 'it', title: 'Italian Site', wplang: 'it_IT' },
];

const SEED_POST_BODY = '<p>Demo body. Switcher below:</p>\n[sc_msls]';

// Root and de are split into two pages, it stays on one, so a link which runs out
// of range on the target blog can be asserted as well.
const PAGED_POST_BODIES: Record<Subsite['slug'], string> = {
  '': '<p>Page one.</p>\n[sc_msls]\n<!--nextpage-->\n<p>Page two.</p>\n[sc_msls]',
  de: '<p>Seite eins.</p>\n[sc_msls]\n<!--nextpage-->\n<p>Seite zwei.</p>\n[sc_msls]',
  it: '<p>Pagina una.</p>\n[sc_msls]',
};

// One post per page, so the blog index of every subsite is paginated without
// seeding eleven posts per blog through wp-cli.
const POSTS_PER_PAGE = 1;

type Created = { id: number; slug: string; link: string };

const WP_ENV_LOCK = path.join(ARTIFACTS_DIR, 'wp-env.lock');

function withWpEnvLock<T>(fn: () => T): T {
  const deadline = Date.now() + 120_000;
  for (;;) {
    try {
      fs.mkdirSync(WP_ENV_LOCK);
      break;
    } catch (e) {
      if ((e as NodeJS.ErrnoException).code !== 'EEXIST' || Date.now() > deadline) {
        throw e;
      }
      Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 100);
    }
  }
  try {
    return fn();
  } finally {
    fs.rmdirSync(WP_ENV_LOCK);
  }
}

const WP_ENV_ATTEMPTS = 3;
const WP_ENV_RETRY_DELAY_MS = 2_000;
const WP_ENV_NETWORK_ERROR =
  /\b(ERR_SOCKET_CLOSED_BEFORE_CONNECTION|ECONNRESET|ETIMEDOUT|EAI_AGAIN)\b/;

/** Runs a wp-env command, retrying when wp-env itself loses its connection. */
function runWpEnv(command: string): string {
  for (let attempt = 1; ; attempt++) {
    try {
      return withWpEnvLock(() =>
        execSync(`npx wp-env run tests-cli ${command}`, {
          encoding: 'utf8',
          stdio: ['ignore', 'pipe', 'pipe'],
        })
      );
    } catch (e) {
      const stderr = String((e as { stderr?: string }).stderr ?? '');
      if (attempt >= WP_ENV_ATTEMPTS || !WP_ENV_NETWORK_ERROR.test(stderr)) {
        throw e;
      }
      console.warn(`wp-env lost its connection, retrying (${attempt}/${WP_ENV_ATTEMPTS - 1})`);
      Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, WP_ENV_RETRY_DELAY_MS);
    }
  }
}

export function wpEnvCli(command: string): string {
  // wp-env prints status lines on stdout (ℹ Starting…, ✔ Ran…). Strip those
  // so callers see only the command output. --quiet is parsed as a positional
  // argument by Docker exec, so we filter post-hoc instead.
  const raw = runWpEnv(command);
  return raw
    .split('\n')
    .filter((line) => !/^[ℹ✔✖]/.test(line))
    .join('\n')
    .trim();
}

function urlFor(slug: Subsite['slug']): string {
  return slug === '' ? BASE_URL : `${BASE_URL}/${slug}`;
}

function storageStatePath(slug: Subsite['slug']): string {
  const name = slug === '' ? 'admin' : `admin-${slug}`;
  return path.join(STORAGE_STATE_DIR, `${name}.json`);
}

function readWpLang(slug: Subsite['slug']): string {
  try {
    return wpEnvCli(`wp option get WPLANG --url=${urlFor(slug)}`);
  } catch {
    // wp-cli exits non-zero when the option does not exist yet.
    return '';
  }
}

function ensureCoreLanguages(): void {
  // WordPress sanitizes WPLANG against get_available_languages(): a locale
  // without an installed translation is silently dropped — and wp-cli still
  // reports "Success". Without the packs every blog stays en_US and MSLS sees
  // three identical languages. See Blog/Collection::get_blog_language(), which
  // reads WPLANG per blog (the msls option's blog_language is not consulted).
  const locales = SUBSITES.map(({ wplang }) => wplang).filter(Boolean);
  if (locales.length === 0) {
    return;
  }

  try {
    wpEnvCli(`wp language core install ${locales.join(' ')}`);
  } catch {
    // Nothing to add — wp-cli exits non-zero when all packs are present.
  }
}

function ensureMultisiteTopology(): void {
  const network = wpEnvCli('wp eval "echo is_multisite() ? \'1\' : \'0\';"');
  if (network !== '1') {
    throw new Error(
      'wp-env tests environment is not multisite. Check .wp-env.json has "multisite": true.'
    );
  }

  ensureCoreLanguages();

  // wp site list has no --slug filter and --path is a global flag, so we list
  // all sites once and match by URL substring.
  const existingUrls = wpEnvCli('wp site list --field=url').split('\n');

  for (const { slug, title, wplang } of SUBSITES) {
    if (slug === '') {
      continue;
    }
    const subUrl = `${urlFor(slug)}/`;
    const exists = existingUrls.some((u) => u.trim() === subUrl);

    if (!exists) {
      const created = wpEnvCli(
        `wp site create --slug=${slug} --title="${title}" --porcelain`
      );
      if (!created) {
        throw new Error(`Failed to create subsite "${slug}"`);
      }
    }

    wpEnvCli(`wp option update WPLANG ${wplang} --url=${urlFor(slug)}`);
    const storedLang = readWpLang(slug);
    if (storedLang !== wplang) {
      throw new Error(
        `WPLANG for "${slug}" is "${storedLang}" instead of "${wplang}". ` +
          'WordPress discards locales that have no installed language pack — ' +
          'check `wp language core list --status=installed`.'
      );
    }
    wpEnvCli(
      `wp option update permalink_structure '/%postname%/' --url=${urlFor(slug)}`
    );
    wpEnvCli(
      `wp option update posts_per_page ${POSTS_PER_PAGE} --url=${urlFor(slug)}`
    );
    // Rewrite rules flush — needed after permalink_structure change.
    wpEnvCli(`wp rewrite flush --hard --url=${urlFor(slug)}`);
  }

  wpEnvCli('wp option update permalink_structure \'/%postname%/\'');
  wpEnvCli(`wp option update posts_per_page ${POSTS_PER_PAGE}`);
  wpEnvCli('wp rewrite flush --hard');
  wpEnvCli('wp plugin activate multisite-language-switcher --network');
}

function ensureMslsBlogLanguages(): void {
  // The plugin needs each blog to know its language via the msls plugin option.
  for (const { slug, wplang } of SUBSITES) {
    const lang = wplang || 'en_US';
    const url = urlFor(slug);
    // Write the plugin option directly. Values must be strings — MSLS
    // Admin.php only coerces bool→string when rendering checkboxes, so an int
    // 1 trips Checkbox::__construct (typed ?string). See includes/Component
    // /Input/Checkbox.php:28.
    const payload = JSON.stringify({
      blog_language: lang,
      display: '0',
      sort_by_description: '',
      activate_autocomplete: '',
      activate_content_import: slug === 'de' ? '1' : '',
      only_with_translation: '',
      output_current_blog: '1',
      content_filter: '1',
      reference_user: '1',
    }).replace(/'/g, "'\"'\"'");
    wpEnvCli(`wp option update msls '${payload}' --format=json --url=${url}`);
  }
}

async function primeStorageStates(): Promise<void> {
  fs.mkdirSync(STORAGE_STATE_DIR, { recursive: true });

  // The same admin user authenticates against every subsite in a multisite
  // install — log in once at the root, then copy that storage state for each
  // subsite. Playwright's request.baseURL path prefix isn't reliably honored
  // by RequestUtils, so we avoid per-subsite REST setup here.
  const rootTarget = storageStatePath('');
  const ctx = await request.newContext({ baseURL: BASE_URL });
  const utils = new RequestUtils(ctx, {
    baseURL: BASE_URL,
    storageStatePath: rootTarget,
  });
  await utils.setupRest();
  await ctx.dispose();

  for (const { slug } of SUBSITES) {
    if (slug === '') continue;
    fs.copyFileSync(rootTarget, storageStatePath(slug));
  }
}

function deleteSeededPosts(): void {
  // Reruns are idempotent: every post of every subsite goes before the sets are
  // created again. wp-env's run wraps Docker exec directly (no shell), so $(...)
  // won't expand — list the IDs in JS, then pass them to delete as args.
  for (const sub of SUBSITES) {
    const url = urlFor(sub.slug);
    const idsRaw = wpEnvCli(
      `wp post list --post_type=post,page --post_status=any --field=ID --format=ids --url=${url}`
    );
    const existing = idsRaw.split(/\s+/).filter(Boolean);
    if (existing.length > 0) {
      wpEnvCli(`wp post delete ${existing.join(' ')} --force --url=${url}`);
    }
  }
}

export function createPostSet(
  slugPrefix: string,
  titlePrefix: string,
  bodies: Record<Subsite['slug'], string>,
  postType = 'post'
): Record<Subsite['slug'], Created> {
  const created: Record<Subsite['slug'], Created> = {} as Record<
    Subsite['slug'],
    Created
  >;

  // Use wp-cli for post creation — Playwright's request baseURL doesn't
  // reliably carry the multisite path prefix into REST calls, so REST POSTs
  // all land on the root site.
  for (const sub of SUBSITES) {
    const url = urlFor(sub.slug);
    const language = sub.slug === '' ? 'en' : sub.slug;
    const slugForUrl = `${slugPrefix}-${language}`;
    const titleEsc = `${titlePrefix} (${language})`
      .replace(/\\/g, '\\\\')
      .replace(/"/g, '\\"');
    const bodyEsc = bodies[sub.slug]
      .replace(/\\/g, '\\\\')
      .replace(/"/g, '\\"');

    const idRaw = wpEnvCli(
      `wp post create --post_type=${postType} --post_status=publish --post_title="${titleEsc}" --post_name=${slugForUrl} --post_content="${bodyEsc}" --porcelain --url=${url}`
    );
    const id = parseInt(idRaw, 10);
    if (!Number.isFinite(id) || id <= 0) {
      throw new Error(
        `Failed to create "${slugForUrl}" on "${sub.slug || 'root'}" (got: ${idRaw})`
      );
    }

    created[sub.slug] = {
      id,
      slug: slugForUrl,
      link: `${url}/${slugForUrl}/`,
    };
  }

  return created;
}

export function linkTranslations(created: Record<Subsite['slug'], Created>): void {
  // Translation links are stored per-blog as the WP option `msls_<post_id>`
  // — a map of foreign-language codes to the post id on that subsite. See
  // includes/Options/Options.php (PREFIX 'msls', SEPARATOR '_'). REST/meta
  // is not used.
  const linkMap: Record<string, number> = {
    en_US: created[''].id,
    de_DE: created.de.id,
    it_IT: created.it.id,
  };

  for (const sub of SUBSITES) {
    const lang = sub.wplang || 'en_US';
    const others: Record<string, number> = { ...linkMap };
    delete others[lang];

    const optionName = `msls_${created[sub.slug].id}`;
    const payload = JSON.stringify(others).replace(/'/g, "'\"'\"'");

    wpEnvCli(
      `wp option update '${optionName}' '${payload}' --format=json --autoload=no --url=${urlFor(sub.slug)}`
    );
  }
}

function seedTranslationLinkedPosts(): void {
  deleteSeededPosts();

  const posts = createPostSet('msls-demo', 'MSLS Demo', {
    '': SEED_POST_BODY,
    de: SEED_POST_BODY,
    it: SEED_POST_BODY,
  });
  linkTranslations(posts);

  const paged = createPostSet('msls-paged', 'MSLS Paged', PAGED_POST_BODIES);
  linkTranslations(paged);

  fs.writeFileSync(
    SEED_FILE,
    JSON.stringify(
      { posts, paged, body: SEED_POST_BODY, pagedBodies: PAGED_POST_BODIES },
      null,
      2
    ),
    'utf8'
  );
}

async function globalSetup(): Promise<void> {
  fs.mkdirSync(ARTIFACTS_DIR, { recursive: true });
  fs.rmSync(WP_ENV_LOCK, { recursive: true, force: true });

  if (process.env.MSLS_SKIP_E2E_SEED === '1') {
    return;
  }

  if (process.env.MSLS_LIVE_ONLY === '1') {
    return;
  }

  ensureMultisiteTopology();
  ensureMslsBlogLanguages();
  await primeStorageStates();
  seedTranslationLinkedPosts();
}

export default globalSetup;
