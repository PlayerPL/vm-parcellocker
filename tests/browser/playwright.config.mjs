import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.VM_BASE_URL || 'http://127.0.0.1:9080';

export default defineConfig({
	testDir: '.',
	testMatch: ['parcellocker.spec.mjs'],
	timeout: 60000,
	expect: {
		timeout: 10000,
	},
	fullyParallel: false,
	workers: 1,
	retries: 0,
	reporter: 'list',
	use: {
		baseURL,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			name: 'desktop-chromium',
			use: { ...devices['Desktop Chrome'] },
		},
		{
			name: 'mobile-pixel7',
			use: { ...devices['Pixel 7'] },
		},
	],
});
