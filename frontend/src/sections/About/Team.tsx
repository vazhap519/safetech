import TeamMemberCard from "@/components/About/TeamMemberCard";
import { getBackendTeam } from "@/lib/backend";
import { getSiteSettings } from "@/lib/site-settings";
import type { TeamMember } from "@/lib/team";
import { translateText } from "@/lib/translations";

function TeamList({
    members,
    profileLabel,
    duplicate = false,
}: {
    members: TeamMember[];
    profileLabel: string;
    duplicate?: boolean;
}) {
    return (
        <ul
            aria-hidden={duplicate || undefined}
            className="team-marquee-group"
            inert={duplicate || undefined}
        >
            {members.map((member) => (
                <li
                    key={`${duplicate ? "duplicate-" : ""}${member.id ?? `${member.firstName}-${member.lastName}`}`}
                >
                    <TeamMemberCard member={member} profileLabel={profileLabel} />
                </li>
            ))}
        </ul>
    );
}

export default async function TeamSection() {
    const [teamMembers, { locale, translations }] = await Promise.all([
        getBackendTeam(),
        getSiteSettings(),
    ]);

    if (!teamMembers.length) return null;

    const fallback = {
        ka: {
            eyebrow: "SafeTech გუნდი",
            title: "ადამიანები SafeTech-ის უკან",
            description:
                "გაიცანით გუნდი, რომელიც პასუხისმგებელია ტექნიკურ დაგეგმვაზე, მონტაჟზე, კონფიგურაციასა და მხარდაჭერაზე.",
            regionLabel: "SafeTech-ის გუნდის წევრები",
            profileLabel: "პროფილის ნახვა",
        },
        en: {
            eyebrow: "SafeTech team",
            title: "The people behind SafeTech",
            description:
                "Meet the team responsible for technical planning, installation, configuration, and support.",
            regionLabel: "SafeTech team members",
            profileLabel: "View profile",
        },
        ru: {
            eyebrow: "Команда SafeTech",
            title: "Люди, стоящие за SafeTech",
            description:
                "Познакомьтесь с командой, отвечающей за техническое планирование, монтаж, настройку и поддержку.",
            regionLabel: "Члены команды SafeTech",
            profileLabel: "Открыть профиль",
        },
    }[locale];

    const eyebrow =
        translateText(translations, "about.team.eyebrow", locale, null) ||
        fallback.eyebrow;
    const title =
        translateText(translations, "about.team.title", locale, null) ||
        fallback.title;
    const teamCopy = translateText(translations, "about.team.description", locale, null)?.trim();
    const internalHints = [
        "გუნდის წევრები და პასუხისმგებლობები იმართება ადმინისტრაციული პანელიდან.",
        "Team members and roles are managed from the administration panel.",
        "Состав команды и роли управляются из административной панели.",
    ];
    const description = teamCopy && !internalHints.includes(teamCopy) ? teamCopy : fallback.description;
    const regionLabel =
        translateText(translations, "about.team.regionLabel", locale, null) ||
        fallback.regionLabel;
    const profileLabel =
        translateText(translations, "about.team.profileLabel", locale, null) ||
        fallback.profileLabel;

    const useMarquee = teamMembers.length >= 4;

    return (
        <section
            aria-labelledby="team-title"
            className="overflow-hidden bg-surface-container-lowest py-unit-xl"
        >
            <header className="mx-auto mb-unit-xl max-w-3xl px-margin-desktop text-center">
                <p className="mb-unit-sm font-mono-sm text-mono-sm uppercase tracking-[0.25em] text-secondary">
                    {eyebrow}
                </p>
                <h2
                    className="font-headline-xl text-headline-xl text-white"
                    id="team-title"
                >
                    {title}
                </h2>
                <p className="mx-auto mt-unit-md max-w-2xl font-body-md text-body-md leading-relaxed text-on-surface-variant">
                    {description}
                </p>
            </header>

            {useMarquee ? (
                <div
                    aria-label={regionLabel}
                    className="team-marquee"
                    role="region"
                >
                    <div className="team-marquee-track">
                        <TeamList members={teamMembers} profileLabel={profileLabel} />
                        <TeamList duplicate members={teamMembers} profileLabel={profileLabel} />
                    </div>
                </div>
            ) : (
                <div
                    aria-label={regionLabel}
                    className="mx-auto flex max-w-6xl flex-wrap justify-center gap-6 px-margin-desktop"
                    role="region"
                >
                    {teamMembers.map((member) => (
                        <TeamMemberCard
                            key={member.id ?? `${member.firstName}-${member.lastName}`}
                            member={member}
                            profileLabel={profileLabel}
                        />
                    ))}
                </div>
            )}
        </section>
    );
}
