import { fileURLToPath } from 'node:url';
import { PHASE_DEVELOPMENT_SERVER } from 'next/constants.js';

export default phase => ({
    ...(phase === PHASE_DEVELOPMENT_SERVER ? {
        async rewrites() {
            return [{ source: '/api/:path*', destination: `${process.env.LARAVEL_API_ORIGIN || 'http://127.0.0.1:8000'}/api/:path*` }];
        },
    } : { output: 'export' }),
    reactStrictMode: true,
    turbopack: { root: fileURLToPath(new URL('.', import.meta.url)) },
});
