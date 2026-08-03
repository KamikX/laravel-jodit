import assert from "node:assert/strict";
import test from "node:test";

import { applyAtomicOptions } from "../../resources/js/atomic-options.js";

test("wraps configured option paths without mutating the defaults", () => {
  const defaults = {
    controls: {
      font: {
        list: {
          Panton: "Panton",
        },
      },
    },
    toolbarSticky: true,
  };
  const atomicValues = [];

  const configuredOptions = applyAtomicOptions(
    defaults,
    ["controls.font.list"],
    (value) => {
      const atomicValue = { atomic: value };

      atomicValues.push(atomicValue);

      return atomicValue;
    },
  );

  assert.deepEqual(configuredOptions.controls.font.list, atomicValues[0]);
  assert.deepEqual(defaults.controls.font.list, { Panton: "Panton" });
  assert.notEqual(configuredOptions.controls, defaults.controls);
  assert.equal(configuredOptions.toolbarSticky, true);
});

test("ignores missing, empty, and invalid atomic option paths", () => {
  let calls = 0;

  const configuredOptions = applyAtomicOptions(
    { controls: { font: { list: ["Panton"] } } },
    ["controls.missing.list", "", null],
    (value) => {
      calls += 1;

      return value;
    },
  );

  assert.equal(calls, 0);
  assert.deepEqual(configuredOptions.controls.font.list, ["Panton"]);
});
