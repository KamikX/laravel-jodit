const loadedScripts = new Map();
const loadedStylesheets = new Map();
const loadedStylesheetGroups = new Map();
const loadedGroups = new Map();
const workerUrls = new Map();
const configuredAceWorkers = new Set();

function normalizeUrl(url) {
  return new URL(url, document.baseURI).href;
}

function uniqueUrls(urls = []) {
  return [...new Set(urls.filter(Boolean).map(normalizeUrl))];
}

function loadStylesheet(url) {
  const normalizedUrl = normalizeUrl(url);

  if (loadedStylesheets.has(normalizedUrl)) {
    return loadedStylesheets.get(normalizedUrl);
  }

  const promise = new Promise((resolve, reject) => {
    const stylesheet = document.createElement("link");

    stylesheet.rel = "stylesheet";
    stylesheet.href = normalizedUrl;
    stylesheet.dataset.laravelJoditAsset = normalizedUrl;
    stylesheet.addEventListener("load", resolve, { once: true });
    stylesheet.addEventListener(
      "error",
      () => reject(new Error(`Unable to load stylesheet: ${normalizedUrl}`)),
      { once: true },
    );

    document.head.append(stylesheet);
  }).catch((error) => {
    loadedStylesheets.delete(normalizedUrl);

    throw error;
  });

  loadedStylesheets.set(normalizedUrl, promise);

  return promise;
}

function loadScript(url, isModule = false) {
  const normalizedUrl = normalizeUrl(url);

  if (loadedScripts.has(normalizedUrl)) {
    return loadedScripts.get(normalizedUrl);
  }

  const promise = new Promise((resolve, reject) => {
    const script = document.createElement("script");

    script.src = normalizedUrl;
    script.async = false;
    script.dataset.laravelJoditAsset = normalizedUrl;

    if (isModule) {
      script.type = "module";
    }

    script.addEventListener("load", resolve, { once: true });
    script.addEventListener(
      "error",
      () => reject(new Error(`Unable to load script: ${normalizedUrl}`)),
      { once: true },
    );

    document.head.append(script);
  }).catch((error) => {
    loadedScripts.delete(normalizedUrl);

    throw error;
  });

  loadedScripts.set(normalizedUrl, promise);

  return promise;
}

async function loadScriptList(urls, isModule = false) {
  for (const url of uniqueUrls(urls)) {
    await loadScript(url, isModule);
  }
}

async function loadGroup(name, dependency, isReady) {
  if (isReady()) {
    return;
  }

  if (loadedGroups.has(name)) {
    return loadedGroups.get(name);
  }

  const primaryUrls = uniqueUrls(dependency?.cdnUrls);
  const localUrls = uniqueUrls(dependency?.localUrls);
  const promise = (async () => {
    if (primaryUrls.length > 0) {
      try {
        await loadScriptList(primaryUrls);

        if (isReady()) {
          return;
        }
      } catch {
        // The local group below is the intentional fallback.
      }
    }

    await loadScriptList(localUrls);

    if (!isReady()) {
      throw new Error(`${name} did not expose its expected browser global.`);
    }
  })().catch((error) => {
    loadedGroups.delete(name);

    throw error;
  });

  loadedGroups.set(name, promise);

  return promise;
}

function configureHtmlBeautify(options = {}) {
  if (
    typeof window.html_beautify !== "function" ||
    window.html_beautify.joditOptionsConfigured === true
  ) {
    return;
  }

  const htmlBeautify = window.html_beautify;
  const configuredHtmlBeautify = (html) => htmlBeautify(html, options);

  Object.defineProperty(configuredHtmlBeautify, "joditOptionsConfigured", {
    value: true,
  });

  window.html_beautify = configuredHtmlBeautify;
}

async function loadStylesheetWithFallback(stylesheet) {
  const primaryUrl = stylesheet?.cdnUrl;
  const localUrl = stylesheet?.localUrl;
  const key = JSON.stringify([primaryUrl || null, localUrl || null]);

  if (loadedStylesheetGroups.has(key)) {
    return loadedStylesheetGroups.get(key);
  }

  const promise = (async () => {
    if (primaryUrl) {
      try {
        await loadStylesheet(primaryUrl);

        return;
      } catch {
        // The local stylesheet below is the intentional fallback.
      }
    }

    if (localUrl) {
      await loadStylesheet(localUrl);
    }
  })().catch((error) => {
    loadedStylesheetGroups.delete(key);

    throw error;
  });

  loadedStylesheetGroups.set(key, promise);

  return promise;
}

async function resolveWorkerUrl(worker) {
  const localUrl = worker?.localUrl ? normalizeUrl(worker.localUrl) : null;

  if (!worker?.cdnUrl) {
    return localUrl;
  }

  const cdnUrl = normalizeUrl(worker.cdnUrl);

  if (workerUrls.has(cdnUrl)) {
    return workerUrls.get(cdnUrl);
  }

  const promise = (async () => {
    try {
      const response = await fetch(cdnUrl);

      if (!response.ok) {
        throw new Error(`Unable to load Ace worker: ${cdnUrl}`);
      }

      const source = await response.text();

      return URL.createObjectURL(
        new Blob([source], { type: "text/javascript" }),
      );
    } catch {
      return localUrl;
    }
  })();

  workerUrls.set(cdnUrl, promise);

  return promise;
}

export async function loadJoditAssets({
  stylesheet,
  jodit,
  beautify,
  ace,
  aceWorker,
  languageScripts = [],
  pluginScripts = [],
}) {
  const stylesheetPromise = loadStylesheetWithFallback(stylesheet);

  await loadGroup("Jodit", jodit, () => Boolean(window.Jodit));
  await loadGroup("js-beautify", beautify, () =>
    Boolean(window.html_beautify),
  );
  configureHtmlBeautify(beautify?.options);
  await loadGroup("Ace", ace, () => Boolean(window.ace));

  const workerUrl = await resolveWorkerUrl(aceWorker);

  if (
    workerUrl &&
    !configuredAceWorkers.has(workerUrl) &&
    window.ace?.config?.setModuleUrl
  ) {
    window.ace.config.setModuleUrl("ace/mode/html_worker", workerUrl);
    configuredAceWorkers.add(workerUrl);
  }

  await loadScriptList(languageScripts, true);
  await loadScriptList(pluginScripts, true);
  await stylesheetPromise;
}
