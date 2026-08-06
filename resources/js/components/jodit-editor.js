import { loadJoditAssets } from "../asset-loader.js";
import { applyAtomicOptions } from "../atomic-options.js";
import {
  createUploadGuard,
  restrictUploaderInputs,
} from "../upload-validation.js";

function waitForNextPaint() {
  return new Promise((resolve) => {
    requestAnimationFrame(() => requestAnimationFrame(resolve));
  });
}

export default function joditEditor({
  state,
  assets,
  languageScripts,
  pluginScripts,
  defaults,
  atomicOptions,
  height,
  minimumHeight,
  fileBrowser,
  connectorUrl,
  buttons,
  debounce,
  disabledPlugins,
  readOnly,
  disabled,
  language,
  disk,
  directory,
  basePath,
  storageScope,
  maxFileSize,
  allowedMimes,
}) {
  let editor = null;
  let syncTimer = null;
  let fallbackInputListener = null;
  let isInitializing = false;
  let isDestroyed = false;
  let isWatchingState = false;
  let fileBrowserType = null;
  const uploadGuard = createUploadGuard({ allowedMimes, maxFileSize });

  const instanceData = () => {
    const data = {};

    if (disk) {
      data.disk = disk;
    }

    if (directory) {
      data.directory = directory;
    }

    if (basePath !== null && basePath !== undefined) {
      data.base_path = basePath;
    }

    if (storageScope) {
      data.storage_scope = storageScope;
    }

    if (fileBrowserType) {
      data.type = fileBrowserType;
    }

    return data;
  };

  const buildConfig = () => {
    const csrfToken =
      document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute("content") ?? "";

    const config = applyAtomicOptions(
      {
        ...defaults,
        height,
        buttons,
      },
      atomicOptions,
      window.Jodit?.atom,
    );

    if (readOnly) {
      config.readonly = true;
    }

    if (disabled) {
      config.disabled = true;
    }

    if (language) {
      config.language = language;
    }

    if (disabledPlugins !== null) {
      config.disablePlugins = disabledPlugins;
    }

    if (fileBrowser && connectorUrl) {
      config.uploader = {
        ...config.uploader,
        url: `${connectorUrl}?action=upload`,
        headers: { "X-CSRF-TOKEN": csrfToken },
        data: instanceData(),
        buildData: uploadGuard.buildData,
        error(error) {
          this.j.message.error(error.message, 4000);
        },
        isSuccess(response) {
          return response === undefined || Boolean(response.success);
        },
        getMessage(response) {
          return response?.message || "";
        },
        process(response) {
          if (response === undefined) {
            return { files: [], baseurl: "", isImages: [] };
          }

          return {
            files: response.data.files,
            baseurl: response.data.baseurl,
            newfilename: response.data.newfilename,
            isImages: response.data.isImages,
            error: response.success ? 0 : 1,
            msg: response.message || "",
          };
        },
      };

      config.filebrowser = {
        ...config.filebrowser,
        isSuccess(response) {
          return Boolean(response.success);
        },
        getMessage(response) {
          return response.message || "";
        },
        ajax: {
          ...config.filebrowser?.ajax,
          url: connectorUrl,
          headers: { "X-CSRF-TOKEN": csrfToken },
          data: instanceData(),
          prepareData(data) {
            return { ...(data ?? {}), ...instanceData() };
          },
        },
        uploader: {
          ...config.filebrowser?.uploader,
          url: `${connectorUrl}?action=upload`,
          headers: { "X-CSRF-TOKEN": csrfToken },
          data: instanceData(),
          buildData: uploadGuard.buildData,
          error(error) {
            this.j.message.error(error.message, 4000);
          },
          isSuccess(response) {
            return response === undefined || Boolean(response.success);
          },
          getMessage(response) {
            return response?.message || "";
          },
          process(response) {
            if (response === undefined) {
              return { files: [], baseurl: "", isImages: [] };
            }

            return {
              files: response.data.files,
              baseurl: response.data.baseurl,
              newfilename: response.data.newfilename,
              isImages: response.data.isImages,
              error: response.success ? 0 : 1,
              msg: response.message || "",
            };
          },
        },
      };
    }

    return config;
  };

  const configureFileBrowser = () => {
    if (!fileBrowser || !connectorUrl) {
      return;
    }

    const browser = editor?.filebrowser;

    if (!browser || typeof browser.open !== "function") {
      return;
    }

    restrictUploaderInputs(editor?.uploader, uploadGuard.allowedExtensions);
    restrictUploaderInputs(
      browser.uploader,
      uploadGuard.allowedExtensions,
      browser.browser,
    );

    const open = browser.open.bind(browser);

    browser.open = (callback, onlyImages) => {
      fileBrowserType = onlyImages ? "images" : "files";

      if (browser.options?.ajax) {
        browser.options.ajax.data = {
          ...instanceData(),
        };
      }

      return open(callback, onlyImages);
    };
  };

  const removeFallbackInputListener = (element) => {
    if (!element || !fallbackInputListener) {
      return;
    }

    element.removeEventListener("input", fallbackInputListener);
    fallbackInputListener = null;
  };

  return {
    state,

    async init() {
      isDestroyed = false;

      if (!isWatchingState) {
        this.$watch("state", (value) => {
          const normalizedValue = value ?? "";

          if (editor && editor.value !== normalizedValue) {
            editor.value = normalizedValue;

            return;
          }

          if (
            fallbackInputListener &&
            this.$refs.editor?.value !== normalizedValue
          ) {
            this.$refs.editor.value = normalizedValue;
          }
        });

        isWatchingState = true;
      }

      await this.initializeEditor();
    },

    async initializeEditor() {
      if (isInitializing || isDestroyed) {
        return;
      }

      isInitializing = true;
      clearTimeout(syncTimer);
      removeFallbackInputListener(this.$refs.editor);

      this.$refs.loading.hidden = false;
      this.$refs.error.hidden = true;
      this.$refs.editorStage.style.visibility = "hidden";
      this.$el.setAttribute("aria-busy", "true");

      try {
        await loadJoditAssets({
          ...assets,
          languageScripts,
          pluginScripts,
        });

        await new Promise((resolve) => this.$nextTick(resolve));

        if (isDestroyed || !this.$refs.editor) {
          return;
        }

        editor?.destruct();
        editor = window.Jodit.make(this.$refs.editor, buildConfig());

        if (typeof editor.waitForReady === "function") {
          await editor.waitForReady();
        }

        if (isDestroyed) {
          return;
        }

        editor.value = this.state ?? "";

        configureFileBrowser();

        editor.events.on("change", (value) => {
          clearTimeout(syncTimer);

          syncTimer = setTimeout(() => {
            this.state = value ?? editor?.value ?? "";
          }, debounce);
        });

        await waitForNextPaint();

        if (isDestroyed) {
          return;
        }

        this.$refs.editorStage.style.visibility = "visible";
        this.$refs.loading.hidden = true;
        this.$el.setAttribute("aria-busy", "false");
      } catch (error) {
        editor?.destruct();
        editor = null;

        if (isDestroyed) {
          return;
        }

        const fallbackEditor = this.$refs.editor;

        fallbackEditor.value = this.state ?? "";
        fallbackEditor.style.display = "";
        fallbackEditor.style.height = "";
        fallbackEditor.style.minHeight = `${minimumHeight}px`;
        fallbackEditor.style.width = "100%";

        fallbackInputListener = (event) => {
          clearTimeout(syncTimer);

          syncTimer = setTimeout(() => {
            this.state = event.target.value;
          }, debounce);
        };

        fallbackEditor.addEventListener("input", fallbackInputListener);
        this.$refs.editorStage.style.visibility = "visible";
        this.$refs.loading.hidden = true;
        this.$refs.error.hidden = false;
        this.$el.setAttribute("aria-busy", "false");

        console.error("[laravel-jodit] Editor initialization failed.", error);
      } finally {
        isInitializing = false;
      }
    },

    destroy() {
      isDestroyed = true;
      clearTimeout(syncTimer);
      removeFallbackInputListener(this.$refs.editor);
      editor?.destruct();
      editor = null;
    },
  };
}
