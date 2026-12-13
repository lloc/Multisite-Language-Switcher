import {
  test,
  expect,
  subsiteUrl,
  storageStatePath,
} from '../../fixtures/msls-fixtures';
import type { SeedPost, SubsiteSlug } from '../../fixtures/msls-fixtures';
import {
  createPostSet,
  linkTranslations,
  wpEnvCli,
} from '../../setup/global-setup';

const DE = subsiteUrl('de');

function links(slug: SubsiteSlug, id: number): Record<string, number> | null {
  try {
    return JSON.parse(
      wpEnvCli(`wp option get msls_${id} --format=json --url=${subsiteUrl(slug)}`)
    );
  } catch {
    return null;
  }
}

test.describe('MSLS admin — trashing and deleting a translation', () => {
  test.describe.configure({ mode: 'serial' });
  test.use({ storageState: storageStatePath('de'), baseURL: DE });

  let pages: Record<SubsiteSlug, SeedPost>;

  test.beforeAll(() => {
    pages = createPostSet(
      'msls-trash',
      'MSLS Trash',
      { '': '<p>en</p>', de: '<p>de</p>', it: '<p>it</p>' },
      'page'
    );
    linkTranslations(pages);
  });

  test.afterAll(() => {
    for (const slug of ['', 'de', 'it'] as const) {
      try {
        wpEnvCli(
          `wp post delete ${pages[slug].id} --force --url=${subsiteUrl(slug)}`
        );
      } catch {
        // Already deleted by the test.
      }
    }
  });

  test('trashing from the list keeps the links and drops the hreflang', async ({
    page,
    request,
  }) => {
    const before = await (await request.get(pages[''].link)).text();
    expect(before).toMatch(/hreflang=["']de/i);

    await page.goto(`${DE}/wp-admin/edit.php?post_type=page`);
    const trash = page.locator(`#post-${pages.de.id} a.submitdelete`);
    const href = await trash.getAttribute('href');
    expect(href).toBeTruthy();
    await page.goto(href as string);

    expect(
      wpEnvCli(`wp post get ${pages.de.id} --field=post_status --url=${DE}`)
    ).toBe('trash');

    expect(links('', pages[''].id)).toEqual({
      de_DE: pages.de.id,
      it_IT: pages.it.id,
    });
    expect(links('it', pages.it.id)).toEqual({
      en_US: pages[''].id,
      de_DE: pages.de.id,
    });
    expect(links('de', pages.de.id)).toEqual({
      en_US: pages[''].id,
      it_IT: pages.it.id,
    });

    const after = await (await request.get(pages[''].link)).text();
    expect(after).not.toMatch(/hreflang=["']de/i);
    expect(after).toMatch(/hreflang=["']it/i);
  });

  test('deleting permanently unlinks it and keeps the others linked', () => {
    wpEnvCli(`wp post delete ${pages.de.id} --force --url=${DE}`);

    expect(links('', pages[''].id)).toEqual({ it_IT: pages.it.id });
    expect(links('it', pages.it.id)).toEqual({ en_US: pages[''].id });
    expect(links('de', pages.de.id)).toBeNull();
  });
});
