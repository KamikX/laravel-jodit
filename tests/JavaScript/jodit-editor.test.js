import assert from "node:assert/strict";
import { stat } from "node:fs/promises";
import test from "node:test";

test("the Filament Alpine component is included in the distributable build", async () => {
  const metadata = await stat(new URL("../../dist/jodit-editor.js", import.meta.url));
  assert.ok(metadata.size > 0);
});
