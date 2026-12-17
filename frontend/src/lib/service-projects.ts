// The CMS assigns projects to categories. Use stable slugs across all locales.
// If a category has mixed work, only show matching examples.
type Rule = { category: string; topic?: RegExp };
const rules = new Map<string, Rule>([
    ["security-camera-installation", { category: "videometvalyureoba" }],
    ["low-voltage-cabling", { category: "susti-denebis-sistemebi" }],
    ["business-it-support", { category: "kompiuteruli-servisi-da-it-mkhardachera" }],
    ["operating-system-installation", {
        category: "kompiuteruli-servisi-da-it-mkhardachera",
        topic: /windows|linux|macos|операционн|ოპერაციული/i,
    }],
    ["network-installation-configuration", {
        category: "susti-denebis-sistemebi", topic: /wi-?fi|router|როუტერ|роутер|mikrotik|omada/i,
    }],
    ["barrier-gate-installation", {
        category: "susti-denebis-sistemebi", topic: /barrier|shlagbaum|შლაგბაუმ|шлагбаум/i,
    }],
    ["intercom-access-control-installation", {
        category: "susti-denebis-sistemebi", topic: /intercom|domofon|დომოფონ|домофон|access.control|დაშვების კონტროლ/i,
    }],
]);

export function projectRule(slug: string) {
    return rules.get(slug);
}

export function chooseProjects<T extends {
    slug: string; category?: string; title?: string; name?: string;
}>(slug: string, projects: T[], limit: number): T[] {
    const rule = projectRule(slug);
    if (!rule) return [];
    return projects.filter((p) =>
        p.category === rule.category &&
        (!rule.topic || rule.topic.test([p.slug, p.name, p.title].join(" "))),
    ).slice(0, Math.max(0, limit));
}
