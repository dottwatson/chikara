import { spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../../..');
const sourceDir = resolve(dirname(fileURLToPath(import.meta.url)), 'skins');
const outDir = resolve(dirname(fileURLToPath(import.meta.url)), '../css/skins');

const text = (family, fallback) => `"${family}", ${fallback}`;
const sans = 'system-ui, sans-serif';
const serif = 'Georgia, serif';
const roman = 'ital,wght@0,400;0,500;0,600;0,700;1,400';

const skins = [
    {
        name: 'quill',
        radius: 0.25,
        body: '#ffffff',
        primary: '#111111',
        font: text('Source Serif 4', serif),
        face: 'Source+Serif+4:ital,wght@0,400;0,500;0,600;0,700;1,400',
        gray: ['#f7f7f7', '#efefef', '#e4e4e4', '#cfcfcf', '#a3a3a3', '#737373', '#404040', '#1f1f1f', '#111111'],
    },
    {
        name: 'quartz',
        radius: 0.2,
        body: '#f6f7f8',
        primary: '#3d4a5c',
        font: text('Inter', sans),
        face: `Inter:${roman}`,
        gray: ['#f6f7f8', '#e8eaed', '#d5d8de', '#b6bcc6', '#8b939f', '#5e6773', '#3e4651', '#2a3038', '#16191d'],
    },
    {
        name: 'inkwell',
        radius: 0.125,
        body: '#ffffff',
        primary: '#1a1a1a',
        font: text('IBM Plex Sans', sans),
        face: `IBM+Plex+Sans:${roman}`,
        gray: ['#f7f7f7', '#ececec', '#d9d9d9', '#bdbdbd', '#8f8f8f', '#5c5c5c', '#3a3a3a', '#242424', '#111111'],
    },
    {
        name: 'ledger',
        radius: 0.2,
        body: '#ffffff',
        primary: '#1d4e89',
        font: text('Source Sans 3', sans),
        face: `Source+Sans+3:${roman}`,
        gray: ['#f5f7fa', '#e8edf3', '#d4dde8', '#b4c2d2', '#8496ab', '#5a6d82', '#3a4d63', '#243447', '#121a24'],
    },
    {
        name: 'harbor',
        radius: 0.25,
        body: '#f3f5f8',
        primary: '#1e3a5f',
        font: text('Libre Franklin', sans),
        face: `Libre+Franklin:${roman}`,
        gray: ['#f3f5f8', '#e6ebf1', '#d5dde6', '#b7c3d1', '#8b9aab', '#5e6e80', '#3d4d5e', '#2a3644', '#161d27'],
    },
    {
        name: 'north',
        radius: 0.25,
        body: '#f2f5f8',
        primary: '#2c4a6e',
        font: text('Manrope', sans),
        face: 'Manrope:wght@400;500;600;700',
        gray: ['#f2f5f8', '#e4eaf1', '#d0dae6', '#b0c0d2', '#8499b0', '#58708a', '#3a5168', '#263646', '#141c26'],
    },
    {
        name: 'mist',
        radius: 0.25,
        body: '#f3f6f8',
        primary: '#2f5a72',
        font: text('Karla', sans),
        face: `Karla:${roman}`,
        gray: ['#f3f6f8', '#e5eef2', '#d2e0e6', '#b3c6d0', '#86a0ad', '#5a7a88', '#3c5966', '#283d47', '#152026'],
    },
    {
        name: 'atelier',
        radius: 0.25,
        body: '#f5f4f2',
        primary: '#3e515c',
        font: text('Outfit', sans),
        face: 'Outfit:wght@400;500;600;700',
        gray: ['#f5f4f2', '#e8e6e3', '#d6d3ce', '#b9b5ae', '#8f8b84', '#64615b', '#45423e', '#2f2d2a', '#1a1917'],
    },
    {
        name: 'grove',
        radius: 0.25,
        body: '#f4f6f4',
        primary: '#2f5d50',
        font: text('Nunito Sans', sans),
        face: `Nunito+Sans:${roman}`,
        gray: ['#f4f6f4', '#e6ece7', '#d3ddd5', '#b4c3b8', '#8aa092', '#5e7366', '#3d5246', '#2a3830', '#151c18'],
    },
    {
        name: 'vellum',
        radius: 0.25,
        body: '#f7f4ef',
        primary: '#3f3a36',
        font: text('Literata', serif),
        face: 'Literata:ital,wght@0,400;0,600;0,700;1,400',
        gray: ['#f7f4ef', '#efeae3', '#e4ddd3', '#cfc6ba', '#a89f93', '#7a7268', '#524c45', '#3a352f', '#1f1c19'],
    },
    {
        name: 'linen',
        radius: 0.25,
        body: '#f6f3ee',
        primary: '#6e4636',
        font: text('Figtree', sans),
        face: `Figtree:${roman}`,
        gray: ['#f6f3ee', '#efe8df', '#e3d8cb', '#cbbbaa', '#a89280', '#7d6858', '#56483d', '#3c322b', '#211c18'],
    },
    {
        name: 'cedar',
        radius: 0.25,
        body: '#f6f4f1',
        primary: '#5c4033',
        font: text('Bitter', serif),
        face: 'Bitter:ital,wght@0,400;0,600;0,700;1,400',
        gray: ['#f6f4f1', '#ebe6df', '#ddd4c8', '#c4b6a6', '#a08e7c', '#756555', '#514538', '#382f27', '#1e1915'],
    },
    {
        name: 'parchment',
        radius: 0.25,
        body: '#f8f4ea',
        primary: '#5c4a32',
        font: text('Libre Baskerville', serif),
        face: 'Libre+Baskerville:ital,wght@0,400;0,700;1,400',
        heading: 700,
        gray: ['#f8f4ea', '#f0e8d6', '#e4d7bc', '#cbb892', '#a89068', '#7d6844', '#564830', '#3b3122', '#211c14'],
    },
];

mkdirSync(sourceDir, { recursive: true });

const preserved = ['clean'];

const jobs = [];

for (const skin of skins) {
    const [g100, g200, g300, g400, g500, g600, g700, g800, g900] = skin.gray;
    const source = resolve(sourceDir, `${skin.name}.scss`);
    const target = resolve(outDir, `${skin.name}.css`);

    writeFileSync(source, `/*! Chikara skin: ${skin.name}. Light and dark. */

@import url("https://fonts.googleapis.com/css2?family=${skin.face}&display=swap");

@import "functions";

$gray-100: ${g100};
$gray-200: ${g200};
$gray-300: ${g300};
$gray-400: ${g400};
$gray-500: ${g500};
$gray-600: ${g600};
$gray-700: ${g700};
$gray-800: ${g800};
$gray-900: ${g900};

$primary: ${skin.primary};
$secondary: $gray-600;
$success: #2f6f4e;
$info: #3e6a7a;
$warning: #8d6a2f;
$danger: #9d3b34;
$light: $gray-100;
$dark: $gray-900;

$body-bg: ${skin.body};
$body-color: $gray-900;
$border-radius: ${skin.radius}rem;
$border-radius-sm: ${Number((skin.radius * 0.7).toFixed(3))}rem;
$border-radius-lg: ${Number((skin.radius * 1.6).toFixed(3))}rem;
$enable-shadows: false;
$link-decoration: none;
$link-hover-decoration: underline;
$font-family-sans-serif: ${skin.font};
$headings-font-weight: ${skin.heading ?? 600};

@import "bootstrap";
`);

    jobs.push(`${source}:${target}`);
}

for (const name of preserved) {
    jobs.push(`${resolve(sourceDir, `${name}.scss`)}:${resolve(outDir, `${name}.css`)}`);
}

const result = spawnSync('npx', [
    'sass',
    ...jobs,
    '--style=compressed',
    '--no-source-map',
    '--load-path=node_modules/bootstrap/scss',
    '--quiet-deps',
    '--silence-deprecation=import,global-builtin,color-functions,if-function',
], { cwd: root, stdio: 'inherit' });

if (result.status !== 0) {
    process.exit(result.status ?? 1);
}

for (const name of [...skins.map((skin) => skin.name), ...preserved]) {
    const target = resolve(outDir, `${name}.css`);
    const css = readFileSync(target, 'utf8').replace(/^\uFEFF/, '').replace(
        /@import"(https:\/\/fonts\.googleapis\.com[^"]+)"/g,
        '@import url("$1")',
    );
    writeFileSync(target, css);
}
