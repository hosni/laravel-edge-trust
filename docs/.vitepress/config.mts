import { defineConfig } from 'vitepress'

export default defineConfig({
  base: '/laravel-edge-trust/',
  title: 'EdgeTrust',
  description: 'Automatically manage trusted proxy IP ranges for Laravel applications.',
  cleanUrls: true,
  lastUpdated: true,

  head: [
    ['meta', { name: 'theme-color', content: '#0f172a' }],
    ['meta', { property: 'og:title', content: 'EdgeTrust' }],
    [
      'meta',
      {
        property: 'og:description',
        content: 'Automatically manage trusted proxy IP ranges for Laravel applications.',
      },
    ],
    ['meta', { property: 'og:url', content: 'https://hosni.github.io/laravel-edge-trust' }],
  ],

  themeConfig: {
    logo: undefined,
    siteTitle: 'EdgeTrust',
    nav: [
      { text: 'Guide', link: '/guide/getting-started' },
      { text: 'Concepts', link: '/concepts/modes' },
      { text: 'Providers', link: '/guides/cloudflare' },
      { text: 'Reference', link: '/reference/config' },
      {
        text: 'GitHub',
        link: 'https://github.com/hosni/laravel-edge-trust',
      },
    ],

    sidebar: [
      {
        text: 'Guide',
        items: [
          { text: 'Getting Started', link: '/guide/getting-started' },
          { text: 'Installation', link: '/guide/installation' },
          { text: 'Configuration', link: '/guide/configuration' },
          { text: 'Troubleshooting', link: '/guide/troubleshooting' },
          { text: 'Upgrade', link: '/guide/upgrade' },
        ],
      },
      {
        text: 'Concepts',
        items: [
          { text: 'Architecture', link: '/concepts/architecture' },
          { text: 'Modes', link: '/concepts/modes' },
          { text: 'Providers', link: '/concepts/providers' },
          { text: 'Archives', link: '/concepts/archives' },
          { text: 'Validation', link: '/concepts/validation' },
          { text: 'Caching', link: '/concepts/caching' },
        ],
      },
      {
        text: 'Guides',
        items: [
          { text: 'Cloudflare', link: '/guides/cloudflare' },
          { text: 'AWS CloudFront', link: '/guides/aws-cloudfront' },
          { text: 'Fastly', link: '/guides/fastly' },
          { text: 'Bunny CDN', link: '/guides/bunny' },
          { text: 'Google Cloud', link: '/guides/google-cloud' },
          { text: 'ArvanCloud', link: '/guides/arvancloud' },
          { text: 'Runtime Sync', link: '/guides/runtime-sync' },
          { text: 'Custom Providers', link: '/guides/custom-providers' },
          { text: 'Custom IP Ranges', link: '/guides/custom-ip-ranges' },
          { text: 'Trust Proxies', link: '/guides/trust-proxies' },
          { text: 'Artisan Commands', link: '/guides/artisan' },
        ],
      },
      {
        text: 'Advanced',
        items: [
          { text: 'Hybrid Mode', link: '/advanced/hybrid-mode' },
          { text: 'Security', link: '/advanced/security' },
          { text: 'Origin Firewall', link: '/advanced/origin-firewall' },
          { text: 'Scheduling', link: '/advanced/scheduling' },
        ],
      },
      {
        text: 'Reference',
        items: [
          { text: 'Configuration', link: '/reference/config' },
          { text: 'Commands', link: '/reference/commands' },
          { text: 'Facade', link: '/reference/facade' },
          { text: 'API', link: '/reference/api' },
        ],
      },
    ],

    socialLinks: [
      { icon: 'github', link: 'https://github.com/hosni/laravel-edge-trust' },
    ],

    footer: {
      message: 'Released under the MIT License.',
      copyright: 'Copyright © Hosni',
    },

    search: {
      provider: 'local',
    },

    editLink: {
      pattern: 'https://github.com/hosni/laravel-edge-trust/edit/main/docs/:path',
      text: 'Edit this page on GitHub',
    },
  },
})
