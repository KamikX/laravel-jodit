import assert from "node:assert/strict";
import test from "node:test";

const appendedAssets = [];
const aceModuleUrls = [];
const beautifyCalls = [];

function exposeHtmlBeautify() {
  global.window.html_beautify = (html, options) => {
    beautifyCalls.push({ html, options });

    return `beautified:${html}`;
  };
}

global.document = {
  baseURI: "https://example.test/admin",
  createElement(tagName) {
    const listeners = {};

    return {
      tagName,
      dataset: {},
      addEventListener(event, callback) {
        listeners[event] = callback;
      },
      dispatch(event) {
        listeners[event]?.();
      },
    };
  },
  head: {
    append(element) {
      const url = element.src ?? element.href;

      appendedAssets.push({
        tagName: element.tagName,
        type: element.type ?? null,
        url,
      });

      queueMicrotask(() => {
        if (url.includes("unavailable")) {
          element.dispatch("error");

          return;
        }

        if (url.endsWith("/local/jodit.js")) {
          global.window.Jodit = {};
        }

        if (
          url.endsWith("/local/beautify.js") ||
          url.endsWith("/cdn/beautify.js")
        ) {
          exposeHtmlBeautify();
        }

        if (url.endsWith("/cdn/ace.js")) {
          global.window.ace = {
            config: {
              setModuleUrl(module, workerUrl) {
                aceModuleUrls.push({ module, workerUrl });
              },
            },
          };
        }

        element.dispatch("load");
      });
    },
  },
};

global.window = {};
global.fetch = async () => {
  throw new Error("CDN worker unavailable");
};

const { loadJoditAssets } =
  await import("../../resources/js/asset-loader.js");

test("prefers CDN assets, falls back locally, preserves order, and deduplicates", async () => {
  const assets = {
    stylesheet: {
      cdnUrl: "/unavailable/jodit.css",
      localUrl: "/local/jodit.css",
    },
    jodit: {
      cdnUrls: ["/unavailable/jodit.js"],
      localUrls: ["/local/jodit.js"],
    },
    beautify: {
      cdnUrls: ["/unavailable/beautify.js"],
      localUrls: ["/local/beautify.js"],
      options: {
        indent_size: 4,
        custom_option: "unrestricted",
      },
    },
    ace: {
      cdnUrls: ["/cdn/ace.js"],
      localUrls: ["/local/ace.js"],
    },
    aceWorker: {
      cdnUrl: "/unavailable/worker-html.js",
      localUrl: "/local/worker-html.js",
    },
    languageScripts: ["/sk_sk.js"],
    pluginScripts: ["/visual-blocks.js", "/custom-layouts.js"],
  };

  await Promise.all([loadJoditAssets(assets), loadJoditAssets(assets)]);

  const configuredHtmlBeautify = global.window.html_beautify;

  assert.equal(configuredHtmlBeautify("<p>Local</p>"), "beautified:<p>Local</p>");
  assert.deepEqual(beautifyCalls, [
    {
      html: "<p>Local</p>",
      options: {
        indent_size: 4,
        custom_option: "unrestricted",
      },
    },
  ]);
  assert.equal(configuredHtmlBeautify.joditOptionsConfigured, true);

  const urls = appendedAssets.map(({ url }) => url);

  assert.ok(
    urls.indexOf("https://example.test/unavailable/jodit.js") <
      urls.indexOf("https://example.test/local/jodit.js"),
  );
  assert.ok(
    urls.indexOf("https://example.test/local/jodit.js") <
      urls.indexOf("https://example.test/unavailable/beautify.js"),
  );
  assert.ok(
    urls.indexOf("https://example.test/local/beautify.js") <
      urls.indexOf("https://example.test/cdn/ace.js"),
  );
  assert.ok(
    urls.indexOf("https://example.test/cdn/ace.js") <
      urls.indexOf("https://example.test/sk_sk.js"),
  );
  assert.ok(
    urls.indexOf("https://example.test/sk_sk.js") <
      urls.indexOf("https://example.test/visual-blocks.js"),
  );
  assert.equal(
    urls.filter((url) => url.endsWith("/local/ace.js")).length,
    0,
  );
  assert.deepEqual(aceModuleUrls, [
    {
      module: "ace/mode/html_worker",
      workerUrl: "https://example.test/local/worker-html.js",
    },
  ]);

  const assetCount = appendedAssets.length;

  await loadJoditAssets(assets);

  assert.equal(appendedAssets.length, assetCount);
  assert.equal(global.window.html_beautify, configuredHtmlBeautify);
});

test("configures a beautifier loaded from a CDN", async () => {
  delete global.window.html_beautify;

  const { loadJoditAssets: loadCdnJoditAssets } = await import(
    "../../resources/js/asset-loader.js?cdn-beautify"
  );

  await loadCdnJoditAssets({
    beautify: {
      cdnUrls: ["/cdn/beautify.js"],
      localUrls: ["/local/beautify.js"],
      options: {
        wrap_line_length: 50,
      },
    },
  });

  assert.equal(
    global.window.html_beautify("<p>CDN</p>"),
    "beautified:<p>CDN</p>",
  );
  assert.deepEqual(beautifyCalls.at(-1), {
    html: "<p>CDN</p>",
    options: {
      wrap_line_length: 50,
    },
  });
  assert.equal(
    appendedAssets.filter(({ url }) => url.endsWith("/local/beautify.js"))
      .length,
    1,
  );
});
