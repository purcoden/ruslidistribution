import React, { useState } from 'react';
import { PackagingStyle } from '../types/distributor';

interface SnackArtworkProps {
  style: PackagingStyle;
  accentColor: string;
  secondaryColor: string;
  brand: string;
  weightLabel: string;
  imageSrc?: string | null;
  altText?: string;
  transparent?: boolean;
  /** A promotion to print across the bottom of the picture. */
  deal?: string;
  className?: string;
}

export const SnackArtwork: React.FC<SnackArtworkProps> = ({
  style,
  accentColor,
  secondaryColor,
  brand,
  weightLabel,
  imageSrc,
  altText,
  transparent = false,
  deal,
  className = 'w-full h-44',
}) => {
  // Which picture didn't load, so another one gets its chance.
  const [failed, setFailed] = useState<string | null>(null);
  const ribbon = deal ? <span className="absolute inset-x-0 bottom-0 z-20 truncate bg-[#0B3E1D] px-2.5 py-1.5 text-left text-[11px] sm:text-xs font-semibold text-white">{deal}</span> : null;
  const shortWeight = weightLabel.split('×')[0]?.trim() || weightLabel;

  if (imageSrc && failed !== imageSrc) {
    return (
      <div
        className={`relative flex items-center justify-center rounded-xl overflow-hidden select-none ${
          transparent ? 'bg-transparent' : 'bg-[#EAF3DD]'
        } ${className}`}
      >
        <img
          src={imageSrc}
          alt={altText ?? `${brand} ${shortWeight}`}
          referrerPolicy="no-referrer"
          onError={() => setFailed(imageSrc)}
          className="w-full h-full object-cover"
        />
        {ribbon}
      </div>
    );
  }

  return (
    <div
      className={`relative flex items-center justify-center rounded-lg overflow-hidden select-none ${
        transparent ? 'bg-transparent' : 'bg-[#F1F4EC]'
      } ${className}`}
    >
      {!transparent && (
        <div
          className="absolute inset-0 opacity-20"
          style={{
            background: `radial-gradient(circle at 75% 25%, ${secondaryColor}, transparent 65%)`,
          }}
        />
      )}
      <svg
        viewBox="0 0 180 140"
        className="w-[84%] h-[84%] drop-shadow-sm relative z-10"
        aria-hidden="true"
      >
        <ellipse cx="90" cy="128" rx="46" ry="6" fill="#14261A" fillOpacity="0.1" />

        {style === 'pouch-chip' && (
          <g>
            <path
              d="M48 22 L132 22 L138 114 C138 120 132 124 126 124 L54 124 C48 124 42 120 42 114 Z"
              fill={accentColor}
            />
            <rect x="48" y="16" width="84" height="10" rx="2" fill={secondaryColor} />
            <path
              d="M44 80 Q90 66 136 80 L138 114 C138 120 132 124 126 124 L54 124 C48 124 42 120 42 114 Z"
              fill="#FFFFFF"
              fillOpacity="0.16"
            />
            <circle cx="90" cy="64" r="24" fill="#FFFFFF" fillOpacity="0.92" />
            <circle cx="84" cy="61" r="7" fill={secondaryColor} />
            <circle cx="97" cy="66" r="8" fill={accentColor} fillOpacity="0.85" />
            <circle cx="88" cy="72" r="5" fill={secondaryColor} />
          </g>
        )}

        {style === 'wafer-box' && (
          <g>
            <rect x="34" y="34" width="96" height="86" rx="6" fill={accentColor} />
            <path
              d="M130 34 L146 26 L146 110 L130 120 Z"
              fill="#14261A"
              fillOpacity="0.22"
            />
            <path d="M34 34 L52 24 L146 26 L130 34 Z" fill={secondaryColor} />
            <rect
              x="44"
              y="48"
              width="76"
              height="44"
              rx="4"
              fill="#FFFFFF"
              fillOpacity="0.94"
            />
          </g>
        )}

        {style === 'jar-nut' && (
          <g>
            <rect x="54" y="18" width="72" height="14" rx="4" fill="#14261A" />
            <rect x="46" y="30" width="88" height="92" rx="14" fill={secondaryColor} />
            <rect x="46" y="46" width="88" height="52" fill={accentColor} />
            <rect
              x="54"
              y="54"
              width="72"
              height="36"
              rx="6"
              fill="#FFFFFF"
              fillOpacity="0.94"
            />
          </g>
        )}

        <text
          x="90"
          y="112"
          textAnchor="middle"
          fill="#FFFFFF"
          fontSize="9"
          fontWeight="700"
          fontFamily="Plus Jakarta Sans, sans-serif"
          opacity="0.95"
        >
          {brand.toUpperCase()} · {shortWeight}
        </text>
      </svg>
      {ribbon}
    </div>
  );
};
