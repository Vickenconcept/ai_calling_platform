import type { CapacitorConfig } from '@capacitor/cli';

/**
 * The mobile app is a native shell around the hosted web app, so both share one
 * set of screens. Set CAPACITOR_SERVER_URL to that address before `npm run mobile:sync`.
 */
const serverUrl = process.env.CAPACITOR_SERVER_URL;

const config: CapacitorConfig = {
    appId: 'com.supremeweb.aicalling',
    appName: 'AI Calling',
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
