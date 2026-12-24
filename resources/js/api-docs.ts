import { createApiReference } from '@scalar/api-reference';
import '@scalar/api-reference/style.css';

/** API-Beschreibung mit Scalar, selbst ausgeliefert: keine Abrufe bei fremden Servern, keine Telemetrie. */
createApiReference('#api-reference', {
    url: '/openapi/time-v1.json',
    withDefaultFonts: false,
    telemetry: false,
    hideDownloadButton: false,
    showDeveloperTools: 'never',
    defaultHttpClient: { targetKey: 'shell', clientKey: 'curl' },
    metaData: { title: 'API – EduKSX-Time' },
});
