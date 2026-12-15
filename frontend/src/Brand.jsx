const paths = {
  moon: 'M20.7 13.5A9 9 0 0 1 10.5 3.3a9 9 0 1 0 10.2 10.2Z',
  sun: 'M17 12a5 5 0 1 1-10 0 5 5 0 0 1 10 0M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1 1M18 18l1 1M5 19l1-1M18 6l1-1',
  upload: 'M12 16V3 M6 9l6-6 6 6 M4 15v5a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-5',
  requests: "M5 3h14v18H5z M9 8h6 M9 12h6 M9 16h3",
  time: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18 M12 7v5l3 2',
  chat: 'M4 4h16v13H9l-5 4z M8 9h8 M8 13h5',
  git: 'M6 3a2 2 0 1 0 0 4 2 2 0 1 0 0-4 M6 7v10 M6 17a2 2 0 1 0 0 4 2 2 0 1 0 0-4 M18 4a2 2 0 1 0 0 4 2 2 0 1 0 0-4 M18 8c0 8-12 2-12 9',
  trend: 'M3 17l7-7 4 4 7-9 M15 5h6v6',
  cash: 'M3 5h18v14H3z M12 9a3 3 0 1 0 0 6 3 3 0 1 0 0-6',

  panel: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
  customers: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4 M13 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
  projects: 'M3 7V5h6l2 2h10v12H3z M3 10h18',
  users: 'M12 22s8-3 8-10V5l-8-3-8 3v7c0 7 8 10 8 10z M9 12l2 2 4-4',
  calendar: 'M3 5h18v16H3z M7 3v4 M17 3v4 M3 9h18 M7 13h2 M12 13h2 M17 13h2 M7 17h2 M12 17h2',
  arrow: 'M5 19 19 5 M8 5h11v11',
  logout: 'M10 17l5-5-5-5 M15 12H3 M14 3h6v18h-6',
}

export function Icon({ name }) {
  return <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round"><path d={paths[name] || paths.arrow} /></svg>
}

export function Brand({ onClick }) {
  const label = <><span className="mark"><Icon name="arrow" /></span><span>Traza<span className="brand-accent">Cost</span></span></>
  return onClick ? <button className="brand" type="button" onClick={onClick}>{label}</button> : <div className="brand">{label}</div>
}

export function TraceArt() {
  return <svg className="trace-art" viewBox="0 0 640 420" fill="none" aria-hidden="true">
    <defs>
      <linearGradient id="traceStroke"><stop stopColor="#9da2ff" stopOpacity=".14" /><stop offset="1" stopColor="#d2afff" stopOpacity=".75" /></linearGradient>
      <linearGradient id="traceFade" x2="0" y2="1"><stop stopColor="#a776ff" stopOpacity=".25" /><stop offset="1" stopColor="#a776ff" stopOpacity="0" /></linearGradient>
      <pattern id="traceGrid" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M32 0H0v32" stroke="#c8aaff" strokeOpacity=".14" /></pattern>
    </defs>
    <path d="M0 0h640v420H0z" fill="url(#traceGrid)" />
    <path d="M0 366 118 306 208 334 310 212 394 252 508 124 640 86v334H0z" fill="url(#traceFade)" />
    <g stroke="url(#traceStroke)" strokeWidth="2"><path d="M0 366 118 306 208 334 310 212 394 252 508 124 640 86" /><path d="M0 405 112 366l96 21 102-67 100 20 132-98 98-28" /><path d="m-26 262 144-52 90 26 102-118 84 26 114-99 132-38" /></g>
    <g fill="#c9a3ff"><circle cx="118" cy="306" r="4" /><circle cx="208" cy="334" r="4" /><circle cx="310" cy="212" r="5" /><circle cx="394" cy="252" r="4" /><circle cx="508" cy="124" r="6" /></g>
    <circle cx="508" cy="124" r="17" stroke="#dfc4ff" strokeOpacity=".55" /><circle cx="508" cy="124" r="28" stroke="#dfc4ff" strokeOpacity=".18" />
    <path d="M508 86V68h46" stroke="#e5ccff" strokeOpacity=".65" strokeDasharray="4 4" />
  </svg>
}
