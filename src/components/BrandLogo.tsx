import React from 'react';

interface BrandLogoProps {
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
  withContainer?: boolean;
  className?: string;
}

const HEIGHT_CLASSES: Record<NonNullable<BrandLogoProps['size']>, string> = {
  xs: 'h-6',
  sm: 'h-8',
  md: 'h-10',
  lg: 'h-12',
  xl: 'h-20',
};

export const BrandLogo: React.FC<BrandLogoProps> = ({
  size = 'md',
  withContainer = true,
  className = '',
}) => {
  const img = (
    <img
      src="/css-logo.jpg"
      alt="Centre for Sports Science"
      className={`${HEIGHT_CLASSES[size]} w-auto object-contain select-none ${
        withContainer ? '' : className
      }`}
    />
  );

  if (!withContainer) {
    return img;
  }

  return (
    <div
      className={`inline-flex items-center justify-center bg-white rounded-xl px-2 py-1 border border-slate-200/80 shadow-2xs shrink-0 ${className}`}
    >
      {img}
    </div>
  );
};
