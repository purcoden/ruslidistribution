/** A drawn living-room corner for the home banner when no product photo is set. */
export function HeroArt({ className = '' }) {
  return (
    <svg viewBox="0 0 420 340" className={className} role="img" aria-label="Armchair with a side table and plant">
      <rect x="196" y="26" width="150" height="214" rx="75" fill="#F7E6D3" />
      <rect x="212" y="42" width="118" height="190" rx="59" fill="#FCF3EA" />
      <ellipse cx="214" cy="306" rx="168" ry="14" fill="#2B1C12" opacity="0.08" />
      {/* plant */}
      <path d="M352 236h44l-6 66h-32z" fill="#D9C2A6" />
      <path d="M352 236h44v8h-44z" fill="#C7AD8E" />
      <path d="M374 238c-2-40-24-60-40-70 18 2 36 18 42 44 2-34 14-58 34-70-12 22-18 52-20 96z" fill="#5E7A45" />
      <path d="M372 238c-10-26-30-36-48-36 16-6 38 4 50 26z" fill="#7E9A60" />
      <path d="M378 238c6-24 22-40 38-44-10 10-20 26-24 44z" fill="#7E9A60" />
      {/* side table */}
      <rect x="290" y="226" width="58" height="8" rx="4" fill="#8A5A36" />
      <path d="M298 234l-6 70M340 234l6 70" stroke="#6E4527" strokeWidth="5" strokeLinecap="round" />
      <path d="M306 226c0-12 6-20 14-20s14 8 14 20z" fill="#EFD9BF" />
      {/* armchair */}
      <path d="M108 302l-8 26M262 302l8 26" stroke="#6E4527" strokeWidth="7" strokeLinecap="round" />
      <path d="M118 296l-4 30M252 296l4 30" stroke="#5A371F" strokeWidth="6" strokeLinecap="round" />
      <path d="M96 134c0-40 30-62 90-62s90 22 90 62v116H96z" fill="#D45A00" />
      <path d="M112 142c0-30 26-48 74-48s74 18 74 48v100H112z" fill="#F06C00" />
      <path d="M124 150c0-22 22-36 62-36s62 14 62 36" fill="none" stroke="#F38B34" strokeWidth="4" strokeLinecap="round" opacity="0.7" />
      <rect x="104" y="222" width="164" height="54" rx="22" fill="#F38B34" />
      <rect x="112" y="226" width="148" height="22" rx="11" fill="#F7AE6E" opacity="0.55" />
      <rect x="64" y="180" width="54" height="118" rx="26" fill="#D45A00" />
      <rect x="254" y="180" width="54" height="118" rx="26" fill="#D45A00" />
      <rect x="70" y="184" width="40" height="22" rx="11" fill="#F38B34" opacity="0.6" />
      <rect x="262" y="184" width="40" height="22" rx="11" fill="#F38B34" opacity="0.6" />
      <rect x="88" y="270" width="196" height="30" rx="14" fill="#B84D04" />
      {/* cushion */}
      <rect x="150" y="164" width="72" height="56" rx="20" fill="#FBF6F0" transform="rotate(-6 186 192)" />
      <path d="M160 176c18 8 36 10 52 2" stroke="#EAD7C2" strokeWidth="3" fill="none" strokeLinecap="round" transform="rotate(-6 186 192)" />
    </svg>
  );
}
