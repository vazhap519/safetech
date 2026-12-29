import "./theme.css";
import NavbarClient from "@/components/Navbar/NavbarClient";
import { SITE_NAME } from "@/lib/seo";
import { getSiteSettings } from "@/lib/site-settings";

export default async function Navbar() {
    const { branding, packagesEnabled } = await getSiteSettings();

    return (
        <>
            <script
                id="safetech-theme"
                dangerouslySetInnerHTML={{ __html: `(function(){
                    var theme;
                    try { theme = localStorage.getItem("safetech-theme"); } catch {}
                    document.documentElement.classList.toggle("dark",
                        theme === "dark" || (theme !== "light" && window.matchMedia("(prefers-color-scheme: dark)").matches));
                })();` }}
            />
            <NavbarClient packagesEnabled={packagesEnabled} siteName={branding.siteName || SITE_NAME} />
        </>
    );
}
