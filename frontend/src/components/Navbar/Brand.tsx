/** Display the original shield and lettering side by side in narrow navigation. */
export default function Brand({ stacked = false }: { stacked?: boolean }) {
  return (
    <span aria-hidden="true" className={stacked ? "st-brand st-stack" : "st-brand"}>
      <span className="st-shield" />
      <span className="st-word" />
    </span>
  );
}
