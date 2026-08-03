import { loadJoditAssets } from "./asset-loader.js";
import { applyAtomicOptions } from "./atomic-options.js";

window.LaravelJodit = {
  ...(window.LaravelJodit ?? {}),
  applyAtomicOptions,
  loadJoditAssets,
};
