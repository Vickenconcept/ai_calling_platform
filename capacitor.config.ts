import { existsSync, readFileSync } from 'node:fs';
import type { CapacitorConfig } from '@capacitor/cli';

/** The app's name is set once, as APP_NAME in .env. */
const env = existsSync('.env') ? readFileSync('.env', 'utf8') : '';
const appName =
    env.match(/^APP_NAME=["']?(.*?)["']?\s*$/m)?.[1] || 'AI Calling';

/**
 * The mobile app is a native shell around the hosted web app, so both share one
 * set of screens. Set CAPACITOR_SERVER_URL to that address before `npm run mobile:sync`.
 */
const serverUrl = process.env.CAPACITOR_SERVER_URL;

const config: CapacitorConfig = {
    appId: 'com.supremeweb.aicalling',
    appName,
    webDir: 'mobile',
    server: serverUrl
        ? {
              url: serverUrl,
              // Plain http is only for trying it against a computer on your own network.
              cleartext: serverUrl.startsWith('http://'),
              errorPath: 'index.html',
          }
        : undefined,
};

export default config;
