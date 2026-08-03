function cloneOption(value) {
  if (Array.isArray(value)) {
    return value.map(cloneOption);
  }

  if (value !== null && typeof value === "object") {
    return Object.fromEntries(
      Object.entries(value).map(([key, nestedValue]) => [
        key,
        cloneOption(nestedValue),
      ]),
    );
  }

  return value;
}

export function applyAtomicOptions(options, atomicOptions = [], atom) {
  const configuredOptions = cloneOption(options ?? {});

  if (!Array.isArray(atomicOptions) || typeof atom !== "function") {
    return configuredOptions;
  }

  for (const path of atomicOptions) {
    if (typeof path !== "string" || path.trim() === "") {
      continue;
    }

    const segments = path.split(".");
    const optionName = segments.pop();
    let parent = configuredOptions;

    for (const segment of segments) {
      if (
        parent === null ||
        typeof parent !== "object" ||
        !Object.hasOwn(parent, segment)
      ) {
        parent = null;
        break;
      }

      parent = parent[segment];
    }

    if (
      parent !== null &&
      typeof parent === "object" &&
      Object.hasOwn(parent, optionName)
    ) {
      parent[optionName] = atom(parent[optionName]);
    }
  }

  return configuredOptions;
}
