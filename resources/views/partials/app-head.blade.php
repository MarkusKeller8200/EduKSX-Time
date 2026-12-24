{{-- Icons aus @eduksx/ui (scripts/eduksx-icons.mjs), Web-Manifest der Stempel-App, Farbschema vor dem ersten Zeichnen --}}
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="apple-mobile-web-app-title" content="Time">
<meta name="theme-color" content="#222222">
{{-- colorSchemeInitScript() aus @eduksx/ui: liest nur feste Werte aus localStorage --}}
<script @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>(function(){try{var s=localStorage.getItem('eduksx:farbschema');if(s!=='light'&&s!=='dark')s='system';var d=s==='dark'||(s==='system'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);var r=document.documentElement;r.classList.toggle('dark',d);r.style.colorScheme=d?'dark':'light';if(localStorage.getItem('eduksx:kontrast')==='an')r.setAttribute('data-kontrast','an');var t=localStorage.getItem('eduksx:theme');if(t==='eduksx')r.removeAttribute('data-theme');else if(t&&/^[a-z0-9-]{1,40}$/.test(t))r.setAttribute('data-theme',t);var k=localStorage.getItem('eduksx:dichte');if(k==='normal')r.removeAttribute('data-dichte');else if(k==='kompakt'||k==='komfortabel')r.setAttribute('data-dichte',k);if(localStorage.getItem('eduksx:bewegung')==='aus')r.setAttribute('data-bewegung','aus');if(localStorage.getItem('eduksx:transparenz')==='aus')r.setAttribute('data-transparenz','aus');}catch(e){}})();</script>
