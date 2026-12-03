// On-device AI for activity photos (free emerging-tech verification). Runs in the office's browser
// with Transformers.js, like the requirement OCR (ocr.js): nothing is sent to an outside service and
// there is no cost. Two models download once from Hugging Face and the browser caches them:
// - CLIP (zero-shot image classification): does the photo show this activity, or a screenshot, a
//   poster, a document, a selfie, an empty place? The labels come from App\Models\ActivityPhoto.
// - YOLOS-tiny (object detection): how many people are visible.
// The models run in a background thread (vision.worker.js), so the page stays responsive while they
// work. The result goes to the server (ActivityVerificationController@vision), which turns it into
// findings.

let worker;
let nextId = 0;
const waiting = new Map();      // id => { resolve, reject, onProgress }

/** One worker per page, kept for later photos so the models load only once. */
function start() {
    if (worker) return worker;
    worker = new Worker(new URL('./vision.worker.js', import.meta.url), { type: 'module' });
    worker.onmessage = ({ data }) => {
        if (data.type === 'progress') {
            waiting.forEach(({ onProgress }) => onProgress?.(data.event));
            return;
        }
        const job = waiting.get(data.id);
        if (!job) return;
        waiting.delete(data.id);
        data.type === 'result' ? job.resolve(data.result) : job.reject(new Error(data.message));
    };
    worker.onerror = (event) => {
        // The worker itself failed (it could not start, or ran out of memory): stop every waiting photo
        // and start a fresh worker next time.
        event.preventDefault?.();
        waiting.forEach(({ reject }) => reject(new Error(event.message || 'The AI could not run in this browser')));
        waiting.clear();
        worker.terminate();
        worker = null;
    };
    return worker;
}

/**
 * What the AI sees in one photo: match (0 to 1, how much it looks like the activity or a community
 * activity), label (the closest prompt's key), other (the closest prompt that isn't an activity) and
 * people (visible persons). A screenshot or poster that contains a photo of people can still score
 * fairly high, so the server judges by how strong the match is (ActivityPhoto::MATCH_FROM).
 *
 * @param {string} url      the photo (same-site, so the session cookie goes with it)
 * @param {string} title    the activity's title
 * @param {object} prompts  key => prompt from the server; `activity` is filled in with the title
 */
export function analyzePhoto(url, title, prompts, onProgress) {
    return new Promise((resolve, reject) => {
        const id = ++nextId;
        waiting.set(id, { resolve, reject, onProgress });
        // The worker resolves relative addresses against its own script, so it gets the full address.
        start().postMessage({ id, url: new URL(url, window.location.href).href, title, prompts: { ...prompts } });
    });
}
