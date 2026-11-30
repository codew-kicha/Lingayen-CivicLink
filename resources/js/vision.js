// On-device AI for activity photos (free emerging-tech verification). Runs in the office's browser
// with Transformers.js, like the requirement OCR (ocr.js): nothing is sent to an outside service and
// there is no cost. Two models download once from Hugging Face and the browser caches them:
// - CLIP (zero-shot image classification): does the photo show this activity, or a screenshot, a
//   poster, a document, a selfie, an empty place? The labels come from App\Models\ActivityPhoto.
// - YOLOS-tiny (object detection): how many people are visible.
// The result goes to the server (ActivityVerificationController@vision), which turns it into findings.
import { pipeline } from '@huggingface/transformers';

let models;

/** Both models, loaded once per page; onProgress gets Transformers.js download events. */
function load(onProgress) {
    models ??= Promise.all([
        pipeline('zero-shot-image-classification', 'Xenova/clip-vit-base-patch32', { dtype: 'q8', progress_callback: onProgress }),
        pipeline('object-detection', 'Xenova/yolos-tiny', { dtype: 'q8', progress_callback: onProgress }),
    ]);
    return models;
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
export async function analyzePhoto(url, title, prompts, onProgress) {
    const [classify, detect] = await load(onProgress);
    const labels = { ...prompts, activity: `a photo of ${title}` };
    const keys = Object.keys(labels);

    const results = await classify(url, keys.map((key) => labels[key]));
    const scoreOf = Object.fromEntries(results.map((r) => [r.label, r.score]));
    const scored = keys.map((key) => [key, scoreOf[labels[key]] ?? 0]).sort((a, b) => b[1] - a[1]);
    const match = (scoreOf[labels.activity] ?? 0) + (scoreOf[labels.community] ?? 0);
    // The closest thing that isn't an activity (a screenshot, a poster...), to say what a weak match resembles.
    const other = scored.find(([key]) => key !== 'activity' && key !== 'community')[0];

    const boxes = await detect(url, { threshold: 0.6 });
    const people = boxes.filter((box) => box.label === 'person').length;

    return { match: Math.min(1, Math.round(match * 1000) / 1000), label: scored[0][0], other, people };
}
