import { test, expect, subsiteUrl } from '../../fixtures/msls-fixtures';
import type { SeedPost, SubsiteSlug } from '../../fixtures/msls-fixtures';
import {
  createPostSet,
  linkTranslations,
  wpEnvCli,
} from '../../setup/global-setup';

const LOCALES: Record<SubsiteSlug, string> = {
  '': 'en_US',
  de: 'de_DE',
  it: 'it_IT',
};
const SLUGS = ['', 'de', 'it'] as const;

function restUrl(slug: SubsiteSlug, type: string, id: number): string {
  return `${subsiteUrl(slug)}/wp-json/wp/v2/${type}/${id}?_fields=id,msls_translations`;
}

test.describe('MSLS REST — msls_translations field', () => {
  for (const slug of SLUGS) {
    test(`post on "${slug || 'root'}" lists the other two languages`, async ({
      request,
      seed,
    }) => {
      const response = await request.get(
        restUrl(slug, 'posts', seed.posts[slug].id)
      );
      expect(response.status()).toBe(200);

      const expected = Object.fromEntries(
        SLUGS.filter((other) => other !== slug).map((other) => [
          LOCALES[other],
          seed.posts[other].link,
        ])
      );
      expect((await response.json()).msls_translations).toEqual(expected);
    });
  }
});

test.describe('MSLS REST — unpublished translations', () => {
  test.describe.configure({ mode: 'serial' });

  let pages: Record<SubsiteSlug, SeedPost> | undefined;

  test.beforeAll(() => {
    pages = createPostSet(
      'msls-rest',
      'MSLS REST',
      { '': '<p>en</p>', de: '<p>de</p>', it: '<p>it</p>' },
      'page'
    );
    linkTranslations(pages);
  });

  test.afterAll(() => {
    if (!pages) {
      return;
    }
    for (const slug of SLUGS) {
      wpEnvCli(
        `wp post delete ${pages[slug].id} --force --url=${subsiteUrl(slug)}`
      );
    }
  });

  test('a draft translation is left out', async ({ request }) => {
    const url = restUrl('', 'pages', pages![''].id);

    const before = await (await request.get(url)).json();
    expect(before.msls_translations).toEqual({
      de_DE: pages!.de.link,
      it_IT: pages!.it.link,
    });

    wpEnvCli(
      `wp post update ${pages!.it.id} --post_status=draft --url=${subsiteUrl('it')}`
    );

    const after = await (await request.get(url)).json();
    expect(after.msls_translations).toEqual({ de_DE: pages!.de.link });
  });

  test('no published translation gives an empty object', async ({
    request,
  }) => {
    wpEnvCli(
      `wp post update ${pages!.de.id} --post_status=draft --url=${subsiteUrl('de')}`
    );

    const response = await request.get(restUrl('', 'pages', pages![''].id));
    expect(await response.text()).toContain('"msls_translations":{}');
  });
});
