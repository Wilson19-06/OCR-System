#!/usr/bin/env python3
"""
ocr_paddle.py — runs PaddleOCR on a single image and prints a JSON
result to stdout. Called from ocr_process.php via shell_exec().

Usage:
    python ocr_paddle.py <image_path> [lang]

lang codes (PaddleOCR): ch (Chinese Simplified + English, default),
chinese_cht (Traditional Chinese), en, japan, korean.

This targets the PaddleOCR 3.x API (ocr.predict(...)), with a fallback
to the older 2.x API (ocr.ocr(...)) in case an older version is
installed. If PaddleOCR changes its result format again in a future
release, run this script directly from a terminal with --debug to see
the raw result object and adjust extract_result() accordingly:

    python ocr_paddle.py test.png ch --debug
"""
import os

# Must be set BEFORE `import paddle` happens (paddleocr imports paddle
# internally). PaddlePaddle 3.3.x has a known bug where its oneDNN/PIR
# executor throws "ConvertPirAttribute2RuntimeAttribute not support
# [pir::ArrayAttribute<pir::DoubleAttribute>]" on CPU inference for
# some models (e.g. the doc-orientation / UVDoc unwarping models).
# Disabling MKL-DNN avoids the buggy code path; CPU inference is a
# little slower but works correctly. See:
# https://github.com/PaddlePaddle/Paddle/issues/77340
os.environ.setdefault("FLAGS_use_mkldnn", "0")

import sys
import json


def fail(message):
    print(json.dumps({'error': message}, ensure_ascii=False))
    sys.exit(1)


def extract_result(res):
    """Pull (texts, scores) out of one PaddleOCR 3.x result object.
    Result objects behave like dicts and/or expose a `.json` property
    shaped roughly like {'res': {'rec_texts': [...], 'rec_scores': [...]}}.
    This tries several known shapes for resilience across versions."""
    data = res

    json_prop = getattr(res, 'json', None)
    if json_prop is not None:
        data = json_prop

    if isinstance(data, dict) and isinstance(data.get('res'), dict):
        data = data['res']

    texts, scores = [], []
    if isinstance(data, dict):
        texts = data.get('rec_texts') or []
        scores = data.get('rec_scores') or []
    else:
        # Last resort: attribute access (some versions expose rec_texts
        # directly as an attribute rather than a dict key).
        texts = getattr(res, 'rec_texts', []) or []
        scores = getattr(res, 'rec_scores', []) or []

    return list(texts), list(scores)


def run_new_api(ocr, image_path, debug=False):
    result = ocr.predict(image_path)
    texts, scores = [], []
    for res in result:
        if debug:
            sys.stderr.write(repr(res) + '\n')
        t, s = extract_result(res)
        texts.extend(t)
        scores.extend(s)
    return texts, scores


def run_legacy_api(ocr, image_path):
    """PaddleOCR 2.x fallback: ocr.ocr(path, cls=True) returns
    [[ [box, (text, score)], ... ]] for a single image."""
    result = ocr.ocr(image_path, cls=True)
    texts, scores = [], []
    if result and result[0]:
        for line in result[0]:
            try:
                _, (text, score) = line
                texts.append(text)
                scores.append(score)
            except (ValueError, TypeError):
                continue
    return texts, scores


def main():
    debug = '--debug' in sys.argv
    args = [a for a in sys.argv[1:] if a != '--debug']

    if len(args) < 1:
        fail('No image path provided. Usage: ocr_paddle.py <image_path> [lang]')

    image_path = args[0]
    lang = args[1] if len(args) > 1 else 'ch'

    if not os.path.isfile(image_path):
        fail(f'Image not found: {image_path}')

    try:
        from paddleocr import PaddleOCR
    except ImportError:
        fail('PaddleOCR is not installed for this Python. Run: pip install paddlepaddle paddleocr')

    ocr = None
    init_errors = []
    # PaddleOCR 3.x accepts lang= directly. Older 2.x also needs
    # use_angle_cls / show_log.
    #
    # The three "use_doc_*" / "use_textline_orientation" flags turn off
    # sub-models (document orientation classification, UVDoc perspective
    # unwarping, text-line orientation) that mainly matter for scanned
    # documents with unknown rotation. The front-end already lets the
    # user crop and manually rotate the image before it gets here, so
    # skipping these saves real CPU time (each one is a full extra
    # model). If you're feeding this script full, badly-skewed photos
    # (not pre-cropped/rotated) and want PaddleOCR to correct that
    # itself, remove the first entry below so it falls through to a
    # slower attempt with everything enabled.
    for kwargs in (
        {'lang': lang, 'use_doc_orientation_classify': False, 'use_doc_unwarping': False, 'use_textline_orientation': False},
        {'lang': lang},
        {'use_angle_cls': True, 'lang': lang, 'show_log': False},
        {'use_angle_cls': True, 'lang': lang},
    ):
        try:
            ocr = PaddleOCR(**kwargs)
            break
        except Exception as e:  # noqa: BLE001 - want to try next signature
            init_errors.append(str(e))
            ocr = None

    if ocr is None:
        fail('Failed to initialize PaddleOCR with lang=' + lang + '. Errors: ' + ' | '.join(init_errors))

    try:
        if hasattr(ocr, 'predict'):
            texts, scores = run_new_api(ocr, image_path, debug=debug)
        else:
            texts, scores = run_legacy_api(ocr, image_path)
    except Exception as e:  # noqa: BLE001 - surface any inference error to PHP/JS
        fail(f'OCR inference failed: {e}')

    full_text = '\n'.join(texts)
    avg_conf = (sum(scores) / len(scores) * 100) if scores else None

    print(json.dumps({
        'text': full_text,
        'confidence': round(avg_conf, 1) if avg_conf is not None else None,
        'lines': len(texts)
    }, ensure_ascii=False))


if __name__ == '__main__':
    main()