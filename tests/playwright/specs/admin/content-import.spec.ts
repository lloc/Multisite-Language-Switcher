import type { Page } from '@playwright/test';
import {
  test,
  expect,
  subsiteUrl,
  storageStatePath,
} from '../../fixtures/msls-fixtures';
import { wpEnvCli } from '../../setup/global-setup';

const ROOT = subsiteUrl('');
const DE = subsiteUrl('de');
const FLAGS = '/var/www/html/wp-content/plugins/multisite-language-switcher/assets/flags';
const TITLE = 'MSLS Import Source';
const CONTENT = '<p>Imported body.</p>';

function field(id: number, name: string, url: string): string {
  return wpEnvCli(`wp post get ${id} --field=${name} --url=${url}`);
}

async function importInto(page: Page, sourceId: number): Promise<number> {
  await page.goto(
    `${DE}/wp-admin/post-new.php?msls_id=${sourceId}&msls_lang=en_US`
  );
  const form = page.locator(`#msls-import-dialog-1-${sourceId} form`);
  await expect(form).toHaveCount(1, { timeout: 15_000 });

  await Promise.all([
    page.waitForURL(/\/wp-admin\/post\.php\?post=\d+/),
    form.evaluate((el: HTMLFormElement) => el.submit()),
  ]);

  expect(page.url().startsWith(`${DE}/wp-admin/`)).toBe(true);
  return Number(new URL(page.url()).searchParams.get('post'));
}

test.describe('MSLS admin — content import', () => {
  test.describe.configure({ mode: 'serial' });
  test.use({ storageState: storageStatePath('de'), baseURL: DE });

  let sourceId = 0;
  let decoyId = 0;
  const imported: number[] = [];

  test.beforeAll(() => {
    sourceId = Number(
      wpEnvCli(
        `wp post create --post_type=page --post_status=publish --post_title="${TITLE}" --post_content="${CONTENT}" --porcelain --url=${ROOT}`
      )
    );
    const thumbnailId = wpEnvCli(
      `wp media import ${FLAGS}/de.png --post_id=${sourceId} --featured_image --porcelain --url=${ROOT}`
    );
    const file = wpEnvCli(
      `wp post meta get ${thumbnailId} _wp_attached_file --url=${ROOT}`
    );
    const title = file.split('/').pop()!.replace(/\.[^.]+$/, '');
    decoyId = Number(
      wpEnvCli(`wp media import ${FLAGS}/it.png --title=${title} --porcelain --url=${DE}`)
    );
  });

  test.afterAll(() => {
    if (imported.length > 0) {
      wpEnvCli(`wp post delete ${imported.join(' ')} --force --url=${DE}`);
    }
    if (decoyId > 0) {
      wpEnvCli(`wp post delete ${decoyId} --force --url=${DE}`);
    }
    if (sourceId > 0) {
      wpEnvCli(`wp post delete ${sourceId} --force --url=${ROOT}`);
    }
  });

  test('imports a page as a linked page with its fields and thumbnail', async ({
    page,
  }) => {
    const id = await importInto(page, sourceId);
    imported.push(id);

    expect(field(id, 'post_type', DE)).toBe('page');
    expect(field(id, 'post_title', DE)).toBe(TITLE);
    expect(field(id, 'post_content', DE)).toContain('Imported body.');

    const thumbnail = wpEnvCli(
      `wp post meta get ${id} _thumbnail_id --url=${DE}`
    );
    expect(Number(thumbnail)).toBeGreaterThan(0);
    expect(Number(thumbnail)).not.toBe(decoyId);

    const links = JSON.parse(
      wpEnvCli(`wp option get msls_${sourceId} --format=json --url=${ROOT}`)
    );
    expect(links.de_DE).toBe(id);
  });

  test('a second import reuses the linked thumbnail', async ({ page }) => {
    const first = imported[0];
    const second = await importInto(page, sourceId);
    imported.push(second);

    expect(
      wpEnvCli(`wp post meta get ${second} _thumbnail_id --url=${DE}`)
    ).toBe(wpEnvCli(`wp post meta get ${first} _thumbnail_id --url=${DE}`));
  });

  test('imports into an existing linked page', async ({ page }) => {
    const id = Number(
      wpEnvCli(
        `wp post create --post_type=page --post_status=draft --post_title="Existing" --post_content="<p>Old body.</p>" --porcelain --url=${DE}`
      )
    );
    imported.push(id);
    wpEnvCli(
      `wp option update msls_${id} '{"en_US":${sourceId}}' --format=json --url=${DE}`
    );
    wpEnvCli(
      `wp option update msls_${sourceId} '{"de_DE":${id}}' --format=json --url=${ROOT}`
    );

    await page.goto(`${DE}/wp-admin/post.php?post=${id}&action=edit`);
    const form = page.locator(`#msls-import-dialog-1-${sourceId} form`);
    await expect(form).toHaveCount(1, { timeout: 15_000 });

    await Promise.all([
      page.waitForResponse(
        (r) => r.request().method() === 'POST' && r.url().includes('/wp-admin/post.php')
      ),
      form.evaluate((el: HTMLFormElement) => el.submit()),
    ]);
    await page.waitForLoadState();

    expect(field(id, 'post_type', DE)).toBe('page');
    expect(field(id, 'post_title', DE)).toBe(TITLE);
    expect(field(id, 'post_content', DE)).toContain('Imported body.');
    expect(
      Number(wpEnvCli(`wp post meta get ${id} _thumbnail_id --url=${DE}`))
    ).toBeGreaterThan(0);
  });
});
