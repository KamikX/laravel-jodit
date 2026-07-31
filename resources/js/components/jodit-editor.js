const loadedScripts = new Map();
const loadedStyles = new Map();

function loadAsset(url, type) {
  if (!url) return Promise.resolve();
  const assets = type === "style" ? loadedStyles : loadedScripts;
  if (assets.has(url)) return assets.get(url);

  const promise = new Promise((resolve, reject) => {
    const element = document.createElement(type === "style" ? "link" : "script");
    if (type === "style") {
      element.rel = "stylesheet";
      element.href = url;
    } else {
      element.src = url;
      element.async = false;
    }
    element.addEventListener("load", resolve, { once: true });
    element.addEventListener("error", reject, { once: true });
    document.head.append(element);
  });

  assets.set(url, promise);
  return promise;
}

export default function joditEditor(options) {
  let editor = null;
  let syncTimer = null;
  let destroyed = false;

  const instanceData = () => ({
    ...(options.disk ? { disk: options.disk } : {}),
    ...(options.directory ? { directory: options.directory } : {}),
  });

  const buildConfig = () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? "";
    const config = { ...options.defaults, height: options.height, buttons: options.buttons };
    if (options.readOnly) config.readonly = true;
    if (options.disabled) config.disabled = true;
    if (options.language) config.language = options.language;
    if (options.disabledPlugins !== null) config.disablePlugins = options.disabledPlugins;

    if (options.fileBrowser && options.connectorUrl) {
      config.uploader = {
        url: `${options.connectorUrl}?action=upload`,
        headers: { "X-CSRF-TOKEN": csrfToken },
        data: instanceData(),
        validate(file) {
          return file.size <= options.maxFileSize * 1024 || `File is too large. Maximum allowed size is ${options.maxFileSize} KB.`;
        },
        isSuccess: (response) => Boolean(response.success),
        getMessage: (response) => response.message || "",
        process: (response) => ({
          files: response.data.files,
          baseurl: response.data.baseurl,
          newfilename: response.data.newfilename,
          isImages: response.data.isImages,
          error: response.success ? 0 : 1,
          msg: response.message || "",
        }),
      };
      config.filebrowser = {
        isSuccess: (response) => Boolean(response.success),
        getMessage: (response) => response.message || "",
        ajax: { url: options.connectorUrl, headers: { "X-CSRF-TOKEN": csrfToken }, data: instanceData() },
        uploader: { url: `${options.connectorUrl}?action=upload`, headers: { "X-CSRF-TOKEN": csrfToken }, data: instanceData() },
      };
    }
    return config;
  };

  return {
    state: options.state,
    async init() {
      destroyed = false;
      this.$watch("state", (value) => {
        if (editor && editor.value !== (value ?? "")) editor.value = value ?? "";
      });
      await loadAsset(options.cdnCss, "style");
      await loadAsset(options.cdnJs, "script");
      for (const script of [...options.languageScripts, ...options.pluginScripts]) await loadAsset(script, "script");
      await new Promise((resolve) => this.$nextTick(resolve));
      if (destroyed || !this.$refs.editor || !window.Jodit) return;
      editor = window.Jodit.make(this.$refs.editor, buildConfig());
      editor.value = this.state ?? "";
      editor.events.on("change", (value) => {
        clearTimeout(syncTimer);
        syncTimer = setTimeout(() => { this.state = value ?? editor?.value ?? ""; }, options.debounce);
      });
    },
    destroy() {
      destroyed = true;
      clearTimeout(syncTimer);
      editor?.destruct();
      editor = null;
    },
  };
}
