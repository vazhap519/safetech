"use client";

import QuickConsultationForm from "@/components/consultation/QuickConsultationForm";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import Typography from "@/components/ui/Typography";

export default function Left() {
    const { t } = useLocalization();
    return (
        <div className="glass-panel min-w-0 rounded-2xl p-unit-md sm:p-unit-lg lg:col-span-7">
            <Typography as="h2" variant="section-title">
                {t("contact.form.title", {
                    ka: "მიიღეთ ტექნიკური კონსულტაცია",
                    en: "Get a technical consultation",
                    ru: "Получите техническую консультацию",
                })}
            </Typography>
            <QuickConsultationForm source="contact-page" />
        </div>
    );
}
