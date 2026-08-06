import assert from "node:assert/strict";
import { readFile, stat } from "node:fs/promises";
import test from "node:test";

const expectedAssets = [
  "ace.min.js",
  "beautify.min.js",
  "jodit-editor.js",
  "jodit.min.css",
  "jodit.min.js",
  "laravel-jodit.js",
  "worker-html.js",
];

test("the distributable build contains all browser assets", async () => {
  for (const asset of expectedAssets) {
    const metadata = await stat(new URL(`../../dist/${asset}`, import.meta.url));

    assert.ok(metadata.size > 0, `${asset} should not be empty`);
  }

  const packageJson = JSON.parse(
    await readFile(new URL("../../package.json", import.meta.url), "utf8"),
  );

  assert.equal(packageJson.dependencies.jodit, "^4.13.16");
  assert.equal(packageJson.dependencies["js-beautify"], "1.14.4");
  assert.equal(packageJson.dependencies["ace-builds"], "1.4.2");

  const filamentBundle = await readFile(
    new URL("../../dist/jodit-editor.js", import.meta.url),
    "utf8",
  );
  const joditStylesheet = await readFile(
    new URL("../../dist/jodit.min.css", import.meta.url),
    "utf8",
  );

  assert.match(filamentBundle, /storage_scope/);
  assert.match(filamentBundle, /prepareData/);
  assert.match(
    joditStylesheet,
    /\.jodit \.jodit-input\.jodit-select\s*{[^}]*padding-right:\s*calc\(var\(--jd-padding-default\) \* 2\)/,
  );
});
