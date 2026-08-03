import assert from "node:assert/strict";
import test from "node:test";

import {
  applyAllowedFileAccept,
  createUploadGuard,
  normalizeAllowedExtensions,
  restrictUploaderInputs,
  validateUploadFile,
} from "../../resources/js/upload-validation.js";

test("normalizes configured extensions", () => {
  assert.deepEqual(normalizeAllowedExtensions(" JPG, .png,jpg, docx "), [
    "jpg",
    "png",
    "docx",
  ]);
});

test("validates extension, size, and reliable MIME type", () => {
  const allowed = "jpg,avif,pdf,docx";

  assert.equal(
    validateUploadFile(
      { name: "PHOTO.JPG", size: 100, type: "" },
      allowed,
      10,
    ),
    null,
  );
  assert.equal(
    validateUploadFile(
      { name: "photo.avif", size: 100, type: "image/avif" },
      allowed,
      10,
    ),
    null,
  );
  assert.match(
    validateUploadFile(
      { name: "photo.png", size: 100, type: "image/png" },
      allowed,
      10,
    ),
    /not allowed/,
  );
  assert.match(
    validateUploadFile(
      { name: "README", size: 100, type: "text/plain" },
      allowed,
      10,
    ),
    /not allowed/,
  );
  assert.match(
    validateUploadFile(
      { name: "photo.jpg", size: 100, type: "image/png" },
      allowed,
      10,
    ),
    /does not match/,
  );
  assert.equal(
    validateUploadFile(
      { name: "report.docx", size: 100, type: "application/zip" },
      allowed,
      10,
    ),
    null,
  );
  assert.match(
    validateUploadFile(
      { name: "photo.jpg", size: 11 * 1024, type: "image/jpeg" },
      allowed,
      10,
    ),
    /too large/,
  );
});

test("buildData rejects invalid files before they are sent", async () => {
  const guard = createUploadGuard({
    allowedMimes: "jpg,pdf",
    maxFileSize: 100,
  });
  const formData = {
    *entries() {
      yield ["directory", "articles"];
      yield [
        "files[0]",
        { name: "malware.exe", size: 10, type: "application/octet-stream" },
      ];
    },
  };

  await assert.rejects(guard.buildData(formData), /not allowed/);
});

test("sets accept on regular and image-only upload inputs", () => {
  const regularInput = fakeInput("*");
  const imageInput = fakeInput("image/*");
  const root = {
    matches: () => false,
    querySelectorAll: () => [regularInput, imageInput],
  };

  applyAllowedFileAccept(root, "jpg,avif,pdf,docx");

  assert.equal(regularInput.accept, ".jpg,.avif,.pdf,.docx");
  assert.equal(imageInput.accept, ".jpg,.avif");
});

test("applies the same accept filter when an uploader binds future inputs", () => {
  const input = fakeInput("*");
  const form = {
    matches: () => false,
    querySelectorAll: () => [input],
  };
  let boundForm = null;
  const uploader = {
    bind(value) {
      boundForm = value;
    },
  };

  restrictUploaderInputs(uploader, ["png", "pdf"]);
  uploader.bind(form);

  assert.equal(boundForm, form);
  assert.equal(input.accept, ".png,.pdf");
});

function fakeInput(initialAccept) {
  return {
    accept: initialAccept,
    getAttribute(name) {
      return name === "accept" ? this.accept : null;
    },
    setAttribute(name, value) {
      if (name === "accept") {
        this.accept = value;
      }
    },
  };
}
