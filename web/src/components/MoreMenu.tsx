import React from 'react';

/** Secondary actions behind one "More" button. Native <details>, closes after a choice. */
export const MoreMenu: React.FC<{ label?: string; children: React.ReactNode }> = ({
  label = 'More',
  children,
}) => (
  <details
    className="more-menu no-print"
    onBlur={(e) => {
      if (!e.currentTarget.contains(e.relatedTarget)) e.currentTarget.open = false;
    }}
  >
    <summary className="btn btn-soft">{label}</summary>
    <div
      className="more-menu-list"
      onClick={(e) => e.currentTarget.parentElement?.removeAttribute('open')}
    >
      {children}
    </div>
  </details>
);
