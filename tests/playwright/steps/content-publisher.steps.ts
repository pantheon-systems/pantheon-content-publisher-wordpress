import { expect, type APIResponse } from '@playwright/test';
import { createBdd } from 'playwright-bdd';
import { BROWSER_UA } from '../constants';
import { wp } from '../wp-cli';

const { Given, When, Then, After } = createBdd();

const DOCUMENT_ID = 'e2e-document';
// Placeholder values: enough for the plugin to consider itself connected, without a real collection.
const CONNECTION = {
  cpub_site_id: 'e2e-collection',
  cpub_api_key: 'e2e-key',
  cpub_encoded_site_url: 'e2e-site',
};

let postId = '';
let previews: APIResponse[] = [];

Given('a collection is connected', async () => {
  for (const [option, value] of Object.entries(CONNECTION)) wp('option', 'update', option, value);
});

Given('a document is published on the site', async () => {
  // The title must differ from the document ID, or WordPress redirects the preview link to the post itself.
  postId = wp('post', 'create', '--post_title=e2e-preview', '--post_status=publish', '--porcelain');
  wp('post', 'meta', 'add', postId, 'cpub_id', DOCUMENT_ID);
});

After({ tags: '@connected' }, async () => {
  for (const option of Object.keys(CONNECTION)) {
    // Fails when the scenario already removed the option, which is fine.
    try { wp('option', 'delete', option); } catch {}
  }
  if (postId) wp('post', 'delete', postId, '--force');
  postId = '';
});

When('a visitor opens the same preview link twice', async ({ playwright, baseURL }) => {
  // No admin cookies: a logged-in request skips the CDN cache.
  const visitor = await playwright.request.newContext({
    baseURL,
    extraHTTPHeaders: { 'Deterrence-Bypass': '1' },
    storageState: { cookies: [], origins: [] },
    ...BROWSER_UA,
  });
  // A new grant per run, so nothing cached earlier can answer.
  const link = `/api/pantheoncloud/document/${DOCUMENT_ID}/?pccGrant=e2e-${Date.now()}&publishingLevel=REALTIME`;
  previews = [await visitor.get(link, { maxRedirects: 0 })];
  // Signatures are per second: wait so that a fresh one is always different.
  await new Promise((resolve) => setTimeout(resolve, 2000));
  previews.push(await visitor.get(link, { maxRedirects: 0 }));
});

Then('each visit gets its own signed preview URL', async () => {
  const signatures = previews.map((response) => {
    expect(response.status(), 'preview link status').toBe(302);
    expect(response.headers()['cache-control'], 'Cache-Control of the preview redirect').toContain('no-cache');
    return new URL(response.headers()['location']).searchParams.get('sig');
  });
  expect(signatures[0], 'signature of the first preview').toBeTruthy();
  expect(signatures[1], 'the second preview reused the first redirect, so it was cached').not.toBe(signatures[0]);
});

// "I press" matches part of the name, and the page also has a "Disconnect collection" button.
When('I confirm with the {string} button', async ({ page }, name: string) => {
  await page.getByRole('button', { name, exact: true }).click();
});
