import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  reactStrictMode: true,
  poweredByHeader: false,
  /** 開発サーバーに web/AGENTS.md を生成させない。規約はルートの AGENTS.md だけにする */
  agentRules: false,
  experimental: { agentUpgrade: false },
};

export default nextConfig;
