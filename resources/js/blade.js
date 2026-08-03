import { loadJoditAssets } from "./asset-loader.js";
import { applyAtomicOptions } from "./atomic-options.js";
import {
  applyAllowedFileAccept,
  createUploadGuard,
  normalizeAllowedExtensions,
  restrictUploaderInputs,
  validateUploadFile,
} from "./upload-validation.js";

window.LaravelJodit = {
  ...(window.LaravelJodit ?? {}),
  applyAtomicOptions,
  applyAllowedFileAccept,
  createUploadGuard,
  loadJoditAssets,
  normalizeAllowedExtensions,
  restrictUploaderInputs,
  validateUploadFile,
};
