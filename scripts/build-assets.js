import { mkdir, rm } from "node:fs/promises";
import { build } from "esbuild";

const outputDirectory = new URL("../dist/", import.meta.url);

await rm(outputDirectory, { recursive: true, force: true });
await mkdir(outputDirectory, { recursive: true });

await build({
  entryPoints: ["resources/js/components/jodit-editor.js"],
  outfile: "dist/jodit-editor.js",
  bundle: true,
  format: "esm",
  minify: true,
  legalComments: "eof",
});
