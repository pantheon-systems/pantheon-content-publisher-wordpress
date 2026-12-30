import 'dotenv/config';
import { execFileSync } from 'child_process';

// CI goes through Terminus. Set WP_CLI (e.g. "wp --path=/srv/wp") to run against another site.
function wpCommand(): string[] {
  if (process.env.WP_CLI) return process.env.WP_CLI.split(' ');
  const { TERMINUS_SITE, TERMINUS_ENV } = process.env;
  if (!TERMINUS_SITE || !TERMINUS_ENV) {
    throw new Error('Set TERMINUS_SITE and TERMINUS_ENV, or WP_CLI, so the tests can seed the site.');
  }
  return ['terminus', 'wp', `${TERMINUS_SITE}.${TERMINUS_ENV}`, '--'];
}

export function wp(...args: string[]): string {
  const [command, ...prefix] = wpCommand();
  return execFileSync(command, [...prefix, ...args], { encoding: 'utf8', timeout: 60000 }).trim();
}
