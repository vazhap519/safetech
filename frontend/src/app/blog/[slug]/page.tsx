import Link from "next/link";
import { notFound } from "next/navigation";
import { blogGuides } from "@/lib/blog-guides";
import { blogMetadata } from "@/lib/blog-metadata";
import { absoluteSiteUrl, SITE_NAME } from "@/lib/seo";

type Props = { params: Promise<{ slug: string }> };

export function generateStaticParams() {
    return blogGuides.map(({ slug }) => ({ slug }));
}

async function getGuide(params: Props["params"]) {
    const { slug } = await params;
    const guide = blogGuides.find((entry) => entry.slug === slug);
    if (!guide) notFound();
    return guide;
}

export async function generateMetadata({ params }: Props) {
    const guide = await getGuide(params);
    return blogMetadata(guide.title, guide.description, `/blog/${guide.slug}`, "article");
}

export default async function GuidePage({ params }: Props) {
    const guide = await getGuide(params);
    const schema = {
        "@context": "https://schema.org", "@type": "Article", headline: guide.title,
        description: guide.description, url: absoluteSiteUrl(`/blog/${guide.slug}`),
        inLanguage: "ka-GE", author: { "@type": "Organization", name: SITE_NAME },
    };
    return (
        <article className="mx-auto max-w-3xl space-y-8 px-5 pb-12 pt-28 md:pt-32">
            <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(schema).replace(/</g, "\\u003c") }} />
            <Link className="text-primary underline" href="/blog">ყველა გზამკვლევი</Link>
            <h1 className="text-3xl font-bold md:text-5xl">{guide.title}</h1>
            <p className="text-lg text-on-surface-variant">{guide.description}</p>
            {guide.sections.map(([heading, body]) => (
                <section key={heading}>
                    <h2 className="text-2xl font-semibold">{heading}</h2>
                    <p className="mt-3 leading-relaxed text-on-surface-variant">{body}</p>
                </section>
            ))}
            <section className="rounded-2xl border border-outline-variant/40 bg-surface-container p-6">
                <h2 className="text-2xl font-semibold">შესაბამისი მომსახურებები და შეთავაზება</h2>
                <ul className="mt-4 space-y-3">
                    {guide.relatedServices.map(([label, href]) => (
                        <li key={href}><Link className="text-primary underline" href={href}>{label}</Link></li>
                    ))}
                </ul>
                <div className="mt-6 flex flex-wrap items-center gap-4">
                    <Link className="rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary-container" href="/contact">მოითხოვეთ ინდივიდუალური შეთავაზება</Link>
                    <a className="text-primary underline" href="tel:+995571430169">დაგვიკავშირდით: 571 430 169</a>
                </div>
            </section>
            <div className="flex flex-wrap gap-4">
                <Link className="text-primary underline" href="/calculators">საორიენტაციო ფასის დათვლა</Link>
                <Link className="text-primary underline" href="/packages">მზა კომპლექტაციების ნახვა</Link>
            </div>
        </article>
    );
}
