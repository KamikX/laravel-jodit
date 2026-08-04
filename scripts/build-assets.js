import { cp, mkdir, readFile, rm, writeFile } from "node:fs/promises";
import { build } from "esbuild";

const outputDirectory = new URL("../dist/", import.meta.url);

await rm(outputDirectory, { recursive: true, force: true });
await mkdir(outputDirectory, { recursive: true });

await build({
  entryPoints: ["resources/js/blade.js"],
  outfile: "dist/laravel-jodit.js",
  bundle: true,
  format: "iife",
  minify: true,
  legalComments: "eof",
});

await build({
  entryPoints: ["resources/js/components/jodit-editor.js"],
  outfile: "dist/jodit-editor.js",
  bundle: true,
  format: "esm",
  minify: true,
  legalComments: "eof",
});

await build({
  entryPoints: ["resources/js/beautify.js"],
  outfile: "dist/beautify.min.js",
  bundle: true,
  format: "iife",
  platform: "browser",
  minify: true,
  legalComments: "eof",
});

await cp("node_modules/jodit/es2021/jodit.min.js", "dist/jodit.min.js");

const [joditCss, joditOverridesCss] = await Promise.all([
  readFile("node_modules/jodit/es2021/jodit.min.css", "utf8"),
  readFile("resources/css/jodit-overrides.css", "utf8"),
]);

await writeFile(
  "dist/jodit.min.css",
  `${joditCss}\n${joditOverridesCss}\n`,
);
await cp(
  "node_modules/ace-builds/src-min-noconflict/worker-html.js",
  "dist/worker-html.js",
);

const aceFiles = [
  "ace.js",
  "mode-html.js",
  "theme-idle_fingers.js",
];
const aceSource = await Promise.all(
  aceFiles.map((file) =>
    readFile(`node_modules/ace-builds/src-min-noconflict/${file}`, "utf8"),
  ),
);

await writeFile("dist/ace.min.js", `${aceSource.join("\n")}\n`);
