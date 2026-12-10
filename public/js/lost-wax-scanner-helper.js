(function (global) {
    'use strict';

    var REQUIRED_DUAL_FORMATS = ['qr_code', 'code_128'];
    var OPTIONAL_NATIVE_FORMATS = ['code_39', 'data_matrix', 'ean_13', 'ean_8', 'upc_a', 'itf'];

    async function resolveScannerEngine(detectorCtor) {
        if (typeof detectorCtor !== 'function') {
            return { engine: 'zxing', formats: [], reason: 'NATIVE_UNAVAILABLE' };
        }

        if (typeof detectorCtor.getSupportedFormats !== 'function') {
            return { engine: 'zxing', formats: [], reason: 'NATIVE_CAPABILITY_UNKNOWN' };
        }

        try {
            var supported = await detectorCtor.getSupportedFormats();
            if (!Array.isArray(supported)) {
                return { engine: 'zxing', formats: [], reason: 'NATIVE_CAPABILITY_UNKNOWN' };
            }

            if (!supported.includes('qr_code')) {
                return { engine: 'zxing', formats: [], reason: 'NATIVE_QR_UNSUPPORTED' };
            }

            if (!supported.includes('code_128')) {
                return { engine: 'zxing', formats: [], reason: 'NATIVE_C128_UNSUPPORTED' };
            }

            var formats = REQUIRED_DUAL_FORMATS.slice();
            OPTIONAL_NATIVE_FORMATS.forEach(function (fmt) {
                if (supported.includes(fmt) && formats.indexOf(fmt) === -1) {
                    formats.push(fmt);
                }
            });

            return { engine: 'native', formats: formats, reason: 'NATIVE_DUAL_SUPPORTED' };
        } catch (err) {
            if (typeof console !== 'undefined' && console.warn) {
                console.warn('BarcodeDetector.getSupportedFormats() failed, falling back to ZXing:', err);
            }
            return { engine: 'zxing', formats: [], reason: 'NATIVE_CHECK_ERROR' };
        }
    }

    function createZxingReader(zxingGlobal, options) {
        if (!zxingGlobal || typeof zxingGlobal.BrowserMultiFormatReader !== 'function' || !zxingGlobal.BarcodeFormat) {
            throw new Error('ZXingBrowser tidak tersedia atau tidak lengkap.');
        }

        var readerOptions = options || {
            delayBetweenScanAttempts: 100,
            delayBetweenScanSuccess: 500,
        };

        var reader = new zxingGlobal.BrowserMultiFormatReader(undefined, readerOptions);
        var fmt = zxingGlobal.BarcodeFormat;
        var formats = [
            fmt.QR_CODE,
            fmt.CODE_128,
            fmt.CODE_39,
            fmt.DATA_MATRIX,
            fmt.EAN_13,
        ].filter(function (v) {
            return v !== undefined && v !== null;
        });

        reader.possibleFormats = formats;
        return reader;
    }

    global.LostWaxScannerHelper = {
        REQUIRED_DUAL_FORMATS: REQUIRED_DUAL_FORMATS,
        OPTIONAL_NATIVE_FORMATS: OPTIONAL_NATIVE_FORMATS,
        resolveScannerEngine: resolveScannerEngine,
        createZxingReader: createZxingReader,
    };
})(typeof globalThis !== 'undefined' ? globalThis : window);
