import { loadJoditAssets } from "./asset-loader.js";

window.LaravelJodit = {
  ...(window.LaravelJodit ?? {}),
  loadJoditAssets,
};

