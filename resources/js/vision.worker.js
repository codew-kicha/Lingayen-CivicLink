// The on-device AI itself (see vision.js), in a background thread: loading the models and reading a
// photo take seconds of processor time, and on the page's own thread that froze clicks, scrolling and
// the progress text. Here the page stays responsive.
import { pipeline, RawImage } from '@huggingface/transformers';

/**
 * The size YOLOS reads a photo at. Its default scaled every photo up to 1333 pixels on the long side,
 * about 20 seconds a photo on an ordinary laptop; at 853 (shortest side 512) it takes about 4.5
 * seconds and counts people about the same (measured on the demo photos, Dec 2026). Smaller than this
 * missed people further away.
 */
const DETECTION_SIZE = { shortest_edge: 512, longest_edge: 853 };

/** Longest side, in pixels, a photo is reduced to before either model reads it. */
const MAX_SIDE = 1024;

let models;

/** Both models, loaded once per worker; download progress goes back to the page. */
function load() {
    const progress = (event) => self.postMessage({ type: 'progress', event: { status: event.status, file: event.file, progress: event.progress } });
    models ??= Promise.all([
        pipeline('zero-shot-image-classification', 'Xenova/clip-vit-base-patch32', { dtype: 'q8', progress_callback: progress }),
        pipeline('object-detection', 'Xenova/yolos-tiny', { dtype: 'q8', progress_callback: progress }),
    ]).then(([classify, detect]) => {
        detect.processor.image_processor.size = DETECTION_SIZE;
        return [classify, detect];
    });
    return models;
}

/**
 * The photo as RGB pixels, reduced to MAX_SIDE. A phone photo is often 4000 pixels wide; decoding it
 * whole only to have the models shrink it again wasted time and memory.
 */
async function readPhoto(url) {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (!response.ok) throw new Error(`The photo could not be loaded (${response.status}).`);
    const bitmap = await createImageBitmap(await response.blob());
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
    const width = Math.max(1, Math.round(bitmap.width * scale));
    const height = Math.max(1, Math.round(bitmap.height * scale));

    const canvas = new OffscreenCanvas(width, height);
    const context = canvas.getContext('2d');
    context.drawImage(bitmap, 0, 0, width, height);
    bitmap.close();
    const rgba = context.getImageData(0, 0, width, height).data;

    const rgb = new Uint8ClampedArray(width * height * 3);
    for (let i = 0, j = 0; i < rgba.length; i += 4, j += 3) {
        rgb[j] = rgba[i];
        rgb[j + 1] = rgba[i + 1];
        rgb[j + 2] = rgba[i + 2];
    }

    return new RawImage(rgb, width, height, 3);
}

async function analyze({ url, title, prompts }) {
    const [classify, detect] = await load();
    const image = await readPhoto(url);
    const labels = { ...prompts, activity: `a photo of ${title}` };
    const keys = Object.keys(labels);

    const results = await classify(image, keys.map((key) => labels[key]));
    const scoreOf = Object.fromEntries(results.map((r) => [r.label, r.score]));
    const scored = keys.map((key) => [key, scoreOf[labels[key]] ?? 0]).sort((a, b) => b[1] - a[1]);
    const match = (scoreOf[labels.activity] ?? 0) + (scoreOf[labels.community] ?? 0);
    // The closest thing that isn't an activity (a screenshot, a poster...), to say what a weak match resembles.
    const other = scored.find(([key]) => key !== 'activity' && key !== 'community')[0];

    const boxes = await detect(image, { threshold: 0.6 });
    const people = boxes.filter((box) => box.label === 'person').length;

    return { match: Math.min(1, Math.round(match * 1000) / 1000), label: scored[0][0], other, people };
}

self.onmessage = async ({ data }) => {
    try {
        self.postMessage({ type: 'result', id: data.id, result: await analyze(data) });
    } catch (error) {
        self.postMessage({ type: 'error', id: data.id, message: error?.message ?? String(error) });
    }
};
