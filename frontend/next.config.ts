import type { NextConfig } from "next";

const isDevelopment = process.env.NODE_ENV === "development";
const apiOrigin = (() => {
  try {
    return new URL(process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000/api").origin;
  } catch {
    return "";
  }
})();

const contentSecurityPolicy = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline' https://www.googletagmanager.com https://googleads.g.doubleclick.net https://connect.facebook.net https://counter.top.ge${isDevelopment ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
  "font-src 'self' https://fonts.gstatic.com data:",
  `img-src 'self' data: blob: ${apiOrigin} https://www.google-analytics.com https://www.google.com https://www.google.ge https://stats.g.doubleclick.net https://ad.doubleclick.net https://googleads.g.doubleclick.net https://pagead2.googlesyndication.com/ccm/collect https://www.facebook.com https://counter.top.ge`,
  `connect-src 'self' ${apiOrigin} https://www.google-analytics.com https://region1.google-analytics.com https://analytics.google.com https://www.google.com https://www.google.ge https://stats.g.doubleclick.net https://ad.doubleclick.net https://www.facebook.com https://connect.facebook.net`,
  "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
  ...(isDevelopment ? [] : ["upgrade-insecure-requests"]),
].join("; ");

const nextConfig: NextConfig = {
  poweredByHeader: false,
  reactStrictMode: true,
  images: {
    // Keep AVIF disabled as defense-in-depth for the image optimization path.
    // WebP preserves modern compression benefits without expanding the active
    // production image format surface.
    formats: ["image/webp"],
    qualities: [68, 75, 82],
    minimumCacheTTL: 2678400,
    remotePatterns: [
      ...(apiOrigin ? [new URL(`${apiOrigin}/storage/**`)] : []),
      new URL("https://i.ytimg.com/vi/**"),
    ],
  },
  async redirects() {
    const aliases: Record<string, string> = {
      "rack-assembly-cable-management": "low-voltage-cabling",
      "custom-computer-build": "operating-system-installation",
      "pos-system-installation": "business-it-support",
      "computer-cleaning-maintenance": "operating-system-installation",
      "patch-panel-installation": "low-voltage-cabling",
      "network-rack-installation": "low-voltage-cabling",
      "network-cable-installation": "low-voltage-cabling",
      "patch-panel-network-outlet-installation": "low-voltage-cabling",
      "cat6-cabling": "low-voltage-cabling",
      "structured-cabling": "low-voltage-cabling",
      "router-wifi-configuration": "network-installation-configuration",
      "lan-installation": "network-installation-configuration",
      "lan-network-installation": "network-installation-configuration",
      "wifi-network-installation": "network-installation-configuration",
      "access-control-installation": "intercom-access-control-installation",
      "access-control-system-installation": "intercom-access-control-installation",
      "ip-camera-installation": "security-camera-installation",
      "barrier-gate-setup": "barrier-gate-installation",
      "it-technical-support": "business-it-support",
    };
    const serviceRedirects = Object.entries(aliases).flatMap(([source, target]) =>
      ["", "/en", "/ru"].flatMap((prefix) => [
        { source: `${prefix}/services/${source}`, destination: `${prefix}/services/${target}`, permanent: true },
        { source: `${prefix}/services/${source}/:city`, destination: `${prefix}/services/${target}/:city`, permanent: true },
      ]),
    );
    const categoryRedirects = ["", "/en", "/ru"].flatMap((prefix) => [
      ...["telecommunications-contractor", "telecommunications-infrastructure"].map((slug) => ({
        source: `${prefix}/services/category/${slug}`,
        destination: `${prefix}/services/category/network-infrastructure`,
        permanent: true,
      })),
      {
        source: `${prefix}/projects/category/video-surveillance`,
        destination: `${prefix}/projects/category/videometvalyureoba`,
        permanent: true,
      },
    ]);
    return [...categoryRedirects, ...serviceRedirects];
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "Content-Security-Policy", value: contentSecurityPolicy },
          { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
          { key: "Cross-Origin-Resource-Policy", value: "same-origin" },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          ...(
            isDevelopment
              ? []
              : [{ key: "Strict-Transport-Security", value: "max-age=63072000; includeSubDomains; preload" }]
          ),
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "X-Frame-Options", value: "DENY" },
        ],
      },
    ];
  },
};

export default nextConfig;
