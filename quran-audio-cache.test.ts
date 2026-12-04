import * as FileSystem from "expo-file-system";
import {
  downloadAyahAudio,
  getAyahAudioCacheKey,
  getAyahAudioCachePath,
  getCachedAyahAudioUri,
  resolveAyahAudioUrl,
} from "../quran-audio-cache";

type MockState = {
  files: Map<string, { exists: boolean; size: number }>;
  directories: Set<string>;
  created: string[];
  downloads: { url: string; uri: string; options: unknown }[];
  failDownload: boolean;
};

jest.mock("expo-file-system", () => {
  const state: MockState = {
    files: new Map(),
    directories: new Set(["file:///cache"]),
    created: [],
    downloads: [],
    failDownload: false,
  };

  class Directory {
    uri: string;

    constructor(...parts: (string | { uri: string })[]) {
      this.uri = parts
        .map((part) => (typeof part === "string" ? part : part.uri))
        .join("/");
    }

    get exists() {
      return state.directories.has(this.uri);
    }

    create() {
      state.directories.add(this.uri);
      state.created.push(this.uri);
    }
  }

  class File {
    uri: string;
    parentDirectory: Directory;

    constructor(directory: Directory, name: string) {
      this.uri = `${directory.uri}/${name}`;
      this.parentDirectory = directory;
    }

    get exists() {
      return state.files.get(this.uri)?.exists ?? false;
    }

    get size() {
      return state.files.get(this.uri)?.size ?? 0;
    }

    info() {
      return { exists: this.exists, size: this.size, uri: this.uri };
    }

    delete() {
      state.files.delete(this.uri);
    }

    static downloadFileAsync = jest.fn(
      async (url: string, file: File, options: unknown) => {
        state.downloads.push({ url, uri: file.uri, options });
        if (state.failDownload) {
          state.files.set(file.uri, { exists: true, size: 1 });
          throw new Error("network failure");
        }
        state.files.set(file.uri, { exists: true, size: 128 });
        return file;
      },
    );
  }

  return {
    Directory,
    File,
    Paths: { cache: { uri: "file:///cache" } },
    __mockState: state,
  };
});

jest.mock("@/data/reciters", () => ({
  buildReciterUrl: jest.fn(() => "https://example.test/remote.mp3"),
}));

jest.mock("@/lib/quran-metadata", () => ({
  globalAyahNumber: jest.fn(() => 1),
}));

const state = (FileSystem as typeof FileSystem & { __mockState: MockState })
  .__mockState;

const options = {
  reciterId: "qul:alafasy",
  surah: 2,
  ayah: 255,
};

describe("quran audio cache", () => {
  beforeEach(() => {
    jest.clearAllMocks();
    state.files.clear();
    state.directories.clear();
    state.directories.add("file:///cache");
    state.created.length = 0;
    state.downloads.length = 0;
    state.failDownload = false;
  });

  it("builds a stable reciter/surah/ayah key and path", () => {
    expect(
      getAyahAudioCacheKey(options.reciterId, options.surah, options.ayah),
    ).toBe("qul_alafasy/2/255");
    expect(
      getAyahAudioCachePath(options.reciterId, options.surah, options.ayah),
    ).toBe("qul_alafasy/2/255.mp3");
  });

  it("resolves to the remote URL until a local file exists", () => {
    expect(
      resolveAyahAudioUrl({
        ...options,
        remoteUrl: "https://mirror.test/a.mp3",
      }),
    ).toBe("https://mirror.test/a.mp3");

    state.files.set("file:///cache/quran-reciter-audio/qul_alafasy/2/255.mp3", {
      exists: true,
      size: 128,
    });

    expect(resolveAyahAudioUrl(options)).toBe(
      "file:///cache/quran-reciter-audio/qul_alafasy/2/255.mp3",
    );
    expect(getCachedAyahAudioUri(options)).toBe(
      "file:///cache/quran-reciter-audio/qul_alafasy/2/255.mp3",
    );
  });

  it("downloads once, creates the cache directory, then reuses the local URI", async () => {
    const first = await downloadAyahAudio(options);
    expect(first).toBe(
      "file:///cache/quran-reciter-audio/qul_alafasy/2/255.mp3",
    );
    expect(FileSystem.File.downloadFileAsync).toHaveBeenCalledTimes(1);
    expect(state.downloads[0].url).toBe("https://example.test/remote.mp3");
    expect(state.downloads[0].options).toEqual({ idempotent: true });
    expect(state.created).toContain(
      "file:///cache/quran-reciter-audio/qul_alafasy/2",
    );

    const second = await downloadAyahAudio(options);
    expect(second).toBe(first);
    expect(FileSystem.File.downloadFileAsync).toHaveBeenCalledTimes(1);
  });

  it("removes a partial file and rejects on download failure", async () => {
    state.failDownload = true;

    await expect(downloadAyahAudio(options)).rejects.toThrow("network failure");
    expect(getCachedAyahAudioUri(options)).toBeNull();
    expect(resolveAyahAudioUrl(options)).toBe(
      "https://example.test/remote.mp3",
    );
  });
});
