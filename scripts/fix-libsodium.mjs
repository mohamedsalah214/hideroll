// libsodium-wrappers-sumo 0.7.x ships an ES module that imports
// ./libsodium-sumo.mjs from its own folder, but the file lives in the
// libsodium-sumo package. Copy it next to the wrapper (runs after npm install).
import { copyFileSync, existsSync } from 'node:fs';

const from = 'node_modules/libsodium-sumo/dist/modules-sumo-esm/libsodium-sumo.mjs';
const to = 'node_modules/libsodium-wrappers-sumo/dist/modules-sumo-esm/libsodium-sumo.mjs';

if (existsSync(from) && !existsSync(to)) {
    copyFileSync(from, to);
}
