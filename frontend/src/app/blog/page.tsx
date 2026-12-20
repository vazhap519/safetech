import Link from "next/link";
import { blogGuides } from "@/lib/blog-guides";
import { blogMetadata } from "@/lib/blog-metadata";
import { absoluteSiteUrl } from "@/lib/seo";

const title = "SafeTech-ის ტექნიკური გზამკვლევები";
const description = "პრაქტიკული რჩევები კამერების მონტაჟის ხარჯზე, IP და ანალოგურ კამერებზე, ოფისის Wi-Fi ქსელის დაგეგმვაზე და სასტუმროებისა და კოტეჯების უსაფრთხოების სისტემებზე.";

export async function generateMetadata() {
    return blogMetadata(title, description, "/blog");
}

export default function BlogPage() {
    const schema = { "@context": "https://schema.org", "@type": "CollectionPage", name: title, description, url: absoluteSiteUrl("/blog"), inLanguage: "ka-GE" };
    return (
        <section className="mx-auto max-w-container-max space-y-8 px-5 pb-12 pt-28 md:px-8 md:pt-32">
            <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(schema).replace(/</g, "\\u003c") }} />
            <h1 className="text-3xl font-bold md:text-5xl">{title}</h1>
            <p className="max-w-3xl text-on-surface-variant">{description}</p>
            <ul className="grid gap-4 md:grid-cols-3">
                {blogGuides.map((guide) => (
                    <li className="rounded-xl border border-outline-variant/40 p-5" key={guide.slug}>
                        <h2 className="text-xl font-semibold"><Link className="hover:underline" href={`/blog/${guide.slug}`}>{guide.title}</Link></h2>
                        <p className="mt-3 text-on-surface-variant">{guide.description}</p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
