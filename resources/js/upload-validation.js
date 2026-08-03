const MIME_TYPES_BY_EXTENSION = {
  jpg: ["image/jpeg"],
  jpeg: ["image/jpeg"],
  png: ["image/png"],
  gif: ["image/gif"],
  webp: ["image/webp"],
  avif: ["image/avif"],
  bmp: ["image/bmp"],
  tif: ["image/tiff"],
  tiff: ["image/tiff"],
  ico: ["image/x-icon", "image/vnd.microsoft.icon"],
  svg: ["image/svg+xml"],
  pdf: ["application/pdf"],
  doc: ["application/msword"],
  docx: [
    "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
  ],
  xls: ["application/vnd.ms-excel"],
  xlsx: [
    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
  ],
  ppt: ["application/vnd.ms-powerpoint"],
  pptx: [
    "application/vnd.openxmlformats-officedocument.presentationml.presentation",
  ],
  zip: ["application/zip", "application/x-zip-compressed"],
  gz: ["application/gzip", "application/x-gzip"],
  rar: ["application/x-rar-compressed", "application/vnd.rar"],
  "7z": ["application/x-7z-compressed"],
  txt: ["text/plain"],
  csv: ["text/csv", "application/csv", "text/plain"],
  json: ["application/json", "text/json"],
  xml: ["application/xml", "text/xml"],
  mp3: ["audio/mpeg"],
  mp4: ["video/mp4"],
};

const KNOWN_MIME_TYPES = new Set(Object.values(MIME_TYPES_BY_EXTENSION).flat());
const UNRELIABLE_MIME_TYPES = new Set([
  "",
  "application/octet-stream",
  "application/zip",
  "application/x-zip-compressed",
]);

export function normalizeAllowedExtensions(value) {
  const values = Array.isArray(value) ? value : String(value ?? "").split(",");

  return [
    ...new Set(
      values
        .map((extension) => String(extension).trim().toLowerCase())
        .map((extension) => extension.replace(/^\.+/, ""))
        .filter((extension) => /^[a-z0-9]+$/.test(extension)),
    ),
  ];
}

export function validateUploadFile(file, allowedMimes, maxFileSize) {
  const allowedExtensions = normalizeAllowedExtensions(allowedMimes);
  const name = String(file?.name ?? "");
  const extensionMatch = name.match(/\.([a-z0-9]+)$/i);
  const extension = extensionMatch?.[1]?.toLowerCase() ?? "";

  if (Number(file?.size ?? 0) > Number(maxFileSize) * 1024) {
    return `File is too large. Maximum allowed size is ${maxFileSize} KB.`;
  }

  if (!extension || !allowedExtensions.includes(extension)) {
    return `File type is not allowed. Allowed extensions: ${allowedExtensions.join(", ")}.`;
  }

  const mimeType = String(file?.type ?? "").trim().toLowerCase();
  const expectedMimeTypes = MIME_TYPES_BY_EXTENSION[extension];

  if (
    expectedMimeTypes &&
    !UNRELIABLE_MIME_TYPES.has(mimeType) &&
    KNOWN_MIME_TYPES.has(mimeType) &&
    !expectedMimeTypes.includes(mimeType)
  ) {
    return `File MIME type does not match the .${extension} extension.`;
  }

  return null;
}

export function createUploadGuard({ allowedMimes, maxFileSize }) {
  const allowedExtensions = normalizeAllowedExtensions(allowedMimes);

  return {
    allowedExtensions,

    buildData(formData) {
      for (const [, value] of formData.entries()) {
        if (!value || typeof value !== "object" || !("name" in value)) {
          continue;
        }

        const message = validateUploadFile(
          value,
          allowedExtensions,
          maxFileSize,
        );

        if (message) {
          return Promise.reject(new Error(message));
        }
      }

      return formData;
    },
  };
}

function acceptValue(input, allowedExtensions) {
  const imageOnly = input.getAttribute("accept") === "image/*";
  const extensions = imageOnly
    ? allowedExtensions.filter((extension) =>
        MIME_TYPES_BY_EXTENSION[extension]?.some((mime) =>
          mime.startsWith("image/"),
        ),
      )
    : allowedExtensions;

  return extensions.length
    ? extensions.map((extension) => `.${extension}`).join(",")
    : ".laravel-jodit-no-allowed-file-type";
}

export function applyAllowedFileAccept(root, allowedMimes) {
  if (!root) {
    return;
  }

  const allowedExtensions = normalizeAllowedExtensions(allowedMimes);
  const inputs = [];

  if (root.matches?.('input[type="file"]')) {
    inputs.push(root);
  }

  inputs.push(...(root.querySelectorAll?.('input[type="file"]') ?? []));

  inputs.forEach((input) => {
    input.setAttribute("accept", acceptValue(input, allowedExtensions));
  });
}

export function restrictUploaderInputs(uploader, allowedMimes, currentRoot) {
  applyAllowedFileAccept(currentRoot, allowedMimes);

  if (!uploader || typeof uploader.bind !== "function") {
    return;
  }

  if (uploader.__laravelJoditAllowedMimesPatched) {
    return;
  }

  const bind = uploader.bind.bind(uploader);

  uploader.bind = (form, ...args) => {
    applyAllowedFileAccept(form, allowedMimes);

    return bind(form, ...args);
  };

  uploader.__laravelJoditAllowedMimesPatched = true;
}
