// Copie la référence des catalogues standard depuis Nest4Quote :
//   node tools/catalog/build-reference.mjs [chemin de Nest4Quote]
// (défaut : ../FastQuoting). Écrit resources/data/catalog/reference.json.
// Les deux applications proposent ainsi les mêmes articles et les mêmes codes
// (règle : tests/Fixtures/catalog-codes.json) sans se synchroniser.
import { readFileSync, writeFileSync, copyFileSync } from 'node:fs'
import { resolve, dirname } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { createHash } from 'node:crypto'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const n4q  = resolve(process.argv[2] || resolve(root, '../FastQuoting'))

const materials = JSON.parse(readFileSync(resolve(n4q, 'backend/auth/materials_catalog.json'), 'utf-8'))
const { TUBES_ISO }   = await import(pathToFileURL(resolve(n4q, 'src/tubes-iso.js')).href)
const { CATALOG_ISO } = await import(pathToFileURL(resolve(n4q, 'src/catalog-iso.js')).href)

const data = {
  // Formats prédéfinis de Nest4Quote (src/app.js, SHEET_PRESETS).
  sheet_formats: [
    { id: 'p1', w: 2500, h: 1250 },
    { id: 'p2', w: 2000, h: 1000 },
    { id: 'p6', w: 3000, h: 1500 },
  ],
  materials: materials.map(m => ({
    id: m.id, code: m.code, name: m.name, family: m.family, density: m.density,
    default_formats: m.default_formats || [],
    thicknesses: (m.thicknesses || []).map(t => ({ t: t.t, price_kg: t.price_kg ?? null })),
  })),
  tube_categories: TUBES_ISO.cats,
  tubes: TUBES_ISO.refs.map(r => ({
    cat: r.catId, ref: r.ref, name: r.name, type: r.type,
    h: r.h ?? null, w: r.w ?? null, t: r.t ?? null, kg_per_m: r.kgPerM ?? null,
  })),
  article_categories: CATALOG_ISO.cats,
  articles: CATALOG_ISO.articles.map(a => ({ cat: a.catId, ref: a.ref, name: a.name, price: a.price ?? null })),
}
const version = createHash('sha256').update(JSON.stringify(data)).digest('hex').slice(0, 12)

writeFileSync(resolve(root, 'resources/data/catalog/reference.json'), JSON.stringify({ version, ...data }, null, 1) + '\n')
copyFileSync(resolve(n4q, 'src/__tests__/fixtures/catalog-codes.json'), resolve(root, 'tests/Fixtures/catalog-codes.json'))
console.log(`reference.json ${version} : ${data.materials.length} matières, ${data.tubes.length} profilés, ${data.articles.length} articles`)
