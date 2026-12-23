/**
 * Real-time Sticky Live QR Code Preview for PHP-Dynamic-Qr-code-NG
 * Zero external network calls; pure client-side canvas generation
 * Supports Linear/Radial Gradients, Eye Corner Marker Styling, and Custom Punchout Shapes
 */
(function (window, document, $) {
    'use strict';

    // -------------------------------------------------------------
    // Compact Embedded Client-side QRCode Generator (Kazuhiko Arase)
    // -------------------------------------------------------------
    function stringToUtf8Bytes(str) {
        if (typeof TextEncoder !== 'undefined') {
            return Array.from(new TextEncoder().encode(str));
        }
        var bytes = [];
        for (var i = 0; i < str.length; i++) {
            var code = str.charCodeAt(i);
            if (code < 0x80) {
                bytes.push(code);
            } else if (code < 0x800) {
                bytes.push(0xc0 | (code >> 6));
                bytes.push(0x80 | (code & 0x3f));
            } else if (code < 0xd800 || code >= 0xe000) {
                bytes.push(0xe0 | (code >> 12));
                bytes.push(0x80 | ((code >> 6) & 0x3f));
                bytes.push(0x80 | (code & 0x3f));
            } else {
                i++;
                code = 0x10000 + (((code & 0x3ff) << 10) | (str.charCodeAt(i) & 0x3ff));
                bytes.push(0xf0 | (code >> 18));
                bytes.push(0x80 | ((code >> 12) & 0x3f));
                bytes.push(0x80 | ((code >> 6) & 0x3f));
                bytes.push(0x80 | (code & 0x3f));
            }
        }
        return bytes;
    }

    function QR8bitByte(data) {
        this.mode = 4;
        this.data = data;
        this.bytes = stringToUtf8Bytes(data);
    }
    QR8bitByte.prototype = {
        getLength: function () {
            return this.bytes.length;
        },
        write: function (buffer) {
            for (var i = 0; i < this.bytes.length; i++) {
                buffer.put(this.bytes[i], 8);
            }
        }
    };

    var QRMode = { MODE_8BIT_BYTE: 4 };
    var QRErrorCorrectLevel = { L: 1, M: 0, Q: 3, H: 2 };
    var QRMaskPattern = {
        PATTERN000: 0, PATTERN001: 1, PATTERN010: 2, PATTERN011: 3,
        PATTERN100: 4, PATTERN101: 5, PATTERN110: 6, PATTERN111: 7
    };

    var QRUtil = {
        PATTERN_POSITION_TABLE: [
            [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34],
            [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50], [6, 30, 54],
            [6, 32, 58], [6, 34, 62], [6, 26, 46, 66], [6, 26, 48, 70],
            [6, 26, 50, 74], [6, 30, 54, 78], [6, 30, 56, 82], [6, 30, 58, 86],
            [6, 34, 62, 90], [6, 28, 50, 72, 94], [6, 26, 50, 74, 98],
            [6, 30, 54, 78, 102], [6, 28, 54, 80, 106], [6, 32, 58, 84, 110],
            [6, 30, 58, 86, 114], [6, 34, 62, 90, 118], [6, 26, 50, 74, 98, 122],
            [6, 30, 54, 78, 102, 126], [6, 26, 52, 78, 104, 130], [6, 30, 56, 82, 108, 134],
            [6, 34, 60, 86, 112, 138], [6, 30, 58, 86, 114, 142], [6, 34, 62, 90, 118, 146],
            [6, 30, 54, 78, 102, 126, 150], [6, 24, 50, 76, 102, 128, 154],
            [6, 28, 54, 80, 106, 132, 158], [6, 32, 58, 84, 110, 136, 162],
            [6, 26, 54, 82, 110, 138, 166], [6, 30, 58, 86, 114, 142, 170]
        ],
        G15: (1 << 10) | (1 << 8) | (1 << 5) | (1 << 4) | (1 << 2) | (1 << 1) | (1 << 0),
        G18: (1 << 12) | (1 << 11) | (1 << 10) | (1 << 9) | (1 << 8) | (1 << 5) | (1 << 2) | (1 << 0),
        G15_MASK: (1 << 14) | (1 << 12) | (1 << 10) | (1 << 4) | (1 << 1),
        getBCHTypeInfo: function (data) {
            var d = data << 10;
            while (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G15) >= 0) {
                d ^= (QRUtil.G15 << (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G15)));
            }
            return ((data << 10) | d) ^ QRUtil.G15_MASK;
        },
        getBCHTypeNumber: function (data) {
            var d = data << 12;
            while (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G18) >= 0) {
                d ^= (QRUtil.G18 << (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G18)));
            }
            return (data << 12) | d;
        },
        getBCHDigit: function (data) {
            var digit = 0;
            while (data !== 0) {
                digit++;
                data >>>= 1;
            }
            return digit;
        },
        getPatternPosition: function (typeNumber) {
            return QRUtil.PATTERN_POSITION_TABLE[typeNumber - 1];
        },
        getMask: function (maskPattern, i, j) {
            switch (maskPattern) {
                case QRMaskPattern.PATTERN000: return (i + j) % 2 === 0;
                case QRMaskPattern.PATTERN001: return i % 2 === 0;
                case QRMaskPattern.PATTERN010: return j % 3 === 0;
                case QRMaskPattern.PATTERN011: return (i + j) % 3 === 0;
                case QRMaskPattern.PATTERN100: return (Math.floor(i / 2) + Math.floor(j / 3)) % 2 === 0;
                case QRMaskPattern.PATTERN101: return (i * j) % 2 + (i * j) % 3 === 0;
                case QRMaskPattern.PATTERN110: return ((i * j) % 2 + (i * j) % 3) % 2 === 0;
                case QRMaskPattern.PATTERN111: return ((i * j) % 3 + (i + j) % 2) % 2 === 0;
                default: throw new Error("bad maskPattern:" + maskPattern);
            }
        },
        _ecPolyCache: Object.create(null),
        getErrorCorrectPolynomial: function (errorCorrectLength) {
            var cached = QRUtil._ecPolyCache[errorCorrectLength];
            if (cached) return cached;
            var a = new QRPolynomial([1], 0);
            for (var i = 0; i < errorCorrectLength; i++) {
                a = a.multiply(new QRPolynomial([1, QRMath.gexp(i)], 0));
            }
            QRUtil._ecPolyCache[errorCorrectLength] = a;
            return a;
        },
        getLengthInBits: function (mode, type) {
            if (1 <= type && type < 10) {
                return 8;
            } else if (type < 27) {
                return 16;
            } else {
                return 16;
            }
        },
        getLostPoint: function (qrCode) {
            var moduleCount = qrCode.getModuleCount();
            var buffer = qrCode.moduleBuffer;
            var lostPoint = 0;
            var last = moduleCount - 1;
            // Border cells have at most 5 neighbors and can never satisfy sameCount > 5.
            // All buffer entries are 0 or 1, so a 3-column sliding sum counts dark neighbors in O(1).
            for (var row = 1; row < last; row++) {
                var rowOffset = row * moduleCount;
                var prevRow = rowOffset - moduleCount;
                var nextRow = rowOffset + moduleCount;
                var cLeft = buffer[prevRow] + buffer[rowOffset] + buffer[nextRow];
                var cMid = buffer[prevRow + 1] + buffer[rowOffset + 1] + buffer[nextRow + 1];
                for (var col = 1; col < last; col++) {
                    var cRight = buffer[prevRow + col + 1] + buffer[rowOffset + col + 1] + buffer[nextRow + col + 1];
                    var dark = buffer[rowOffset + col];
                    var ones = cLeft + cMid + cRight - dark;
                    var sameCount = dark ? ones : (8 - ones);
                    if (sameCount > 5) lostPoint += (sameCount - 2);
                    cLeft = cMid;
                    cMid = cRight;
                }
            }
            return lostPoint;
        }
    };

    var QRMath = {
        glog: function (n) {
            if (n < 1) throw new Error("glog(" + n + ")");
            return QRMath.LOG_TABLE[n];
        },
        gexp: function (n) {
            while (n < 0) n += 255;
            while (n >= 255) n -= 255;
            return QRMath.EXP_TABLE[n];
        },
        EXP_TABLE: new Array(256),
        LOG_TABLE: new Array(256)
    };
    for (var i = 0; i < 8; i++) QRMath.EXP_TABLE[i] = 1 << i;
    for (var i = 8; i < 256; i++) QRMath.EXP_TABLE[i] = QRMath.EXP_TABLE[i - 4] ^ QRMath.EXP_TABLE[i - 5] ^ QRMath.EXP_TABLE[i - 6] ^ QRMath.EXP_TABLE[i - 8];
    for (var i = 0; i < 255; i++) QRMath.LOG_TABLE[QRMath.EXP_TABLE[i]] = i;

    function QRPolynomial(num, shift) {
        if (num.length === undefined) throw new Error(num.length + "/" + shift);
        var offset = 0;
        while (offset < num.length && num[offset] === 0) offset++;
        this.num = new Array(num.length - offset + shift);
        for (var i = 0; i < num.length - offset; i++) this.num[i] = num[i + offset];
    }
    QRPolynomial.prototype = {
        get: function (index) { return this.num[index]; },
        getLength: function () { return this.num.length; },
        multiply: function (e) {
            var num = new Array(this.getLength() + e.getLength() - 1);
            for (var i = 0; i < this.getLength(); i++) {
                for (var j = 0; j < e.getLength(); j++) {
                    num[i + j] ^= QRMath.gexp(QRMath.glog(this.get(i)) + QRMath.glog(e.get(j)));
                }
            }
            return new QRPolynomial(num, 0);
        },
        mod: function (e) {
            var len = this.num.length;
            var eLen = e.num.length;
            if (len < eLen) return this;
            var num = new Array(len);
            for (var i = 0; i < len; i++) num[i] = this.num[i] || 0;
            var eNum = e.num;
            var eLog0 = QRMath.glog(eNum[0]);
            var eLogs = new Array(eLen);
            for (var j = 0; j < eLen; j++) eLogs[j] = QRMath.glog(eNum[j]);
            var offset = 0;
            while (len - offset >= eLen) {
                if (num[offset] !== 0) {
                    var ratio = QRMath.glog(num[offset]) - eLog0;
                    for (var k = 0; k < eLen; k++) {
                        num[offset + k] ^= QRMath.gexp(eLogs[k] + ratio);
                    }
                }
                offset++;
            }
            return new QRPolynomial(num.slice(offset), 0);
        }
    };

    function QRRSBlock(totalCount, dataCount) {
        this.totalCount = totalCount;
        this.dataCount = dataCount;
    }
    QRRSBlock.RS_BLOCK_TABLE = [
        [1, 26, 19], [1, 26, 16], [1, 26, 13], [1, 26, 9],
        [1, 44, 34], [1, 44, 28], [1, 44, 22], [1, 44, 16],
        [1, 70, 55], [1, 70, 44], [2, 35, 17], [2, 35, 13],
        [1, 100, 80], [2, 50, 32], [2, 50, 24], [4, 25, 9],
        [1, 134, 108], [2, 67, 43], [2, 33, 15, 2, 34, 16], [2, 33, 11, 2, 34, 12],
        [2, 86, 68], [4, 43, 27], [4, 43, 19], [4, 43, 15],
        [2, 98, 78], [4, 49, 31], [2, 32, 14, 4, 33, 15], [4, 39, 13, 1, 40, 14],
        [2, 121, 97], [2, 60, 38, 2, 61, 39], [4, 40, 18, 2, 41, 19], [4, 40, 14, 2, 41, 15],
        [2, 146, 116], [3, 58, 36, 2, 59, 37], [4, 36, 16, 4, 37, 17], [4, 36, 12, 4, 37, 13],
        [2, 86, 68, 2, 87, 69], [4, 69, 43, 1, 70, 44], [6, 43, 19, 2, 44, 20], [6, 43, 15, 2, 44, 16],
        [4, 101, 81], [1, 80, 50, 4, 81, 51], [4, 50, 22, 4, 51, 23], [3, 36, 12, 8, 37, 13],
        [2, 116, 92, 2, 117, 93], [6, 58, 36, 2, 59, 37], [4, 46, 20, 6, 47, 21], [7, 42, 14, 4, 43, 15],
        [4, 133, 107], [8, 59, 37, 1, 60, 38], [8, 44, 20, 4, 45, 21], [12, 33, 11, 4, 34, 12],
        [3, 145, 115, 1, 146, 116], [4, 64, 40, 5, 65, 41], [11, 36, 16, 5, 37, 17], [11, 36, 12, 5, 37, 13],
        [5, 109, 87, 1, 110, 88], [5, 65, 41, 5, 66, 42], [5, 54, 24, 7, 55, 25], [11, 36, 12, 7, 37, 13],
        [5, 122, 98, 1, 123, 99], [7, 73, 45, 3, 74, 46], [15, 43, 19, 2, 44, 20], [3, 45, 15, 13, 46, 16],
        [1, 135, 107, 5, 136, 108], [10, 74, 46, 1, 75, 47], [1, 50, 22, 15, 51, 23], [2, 42, 14, 17, 43, 15],
        [5, 150, 120, 1, 151, 121], [9, 69, 43, 4, 70, 44], [17, 50, 22, 1, 51, 23], [2, 42, 14, 19, 43, 15],
        [3, 141, 113, 4, 142, 114], [3, 70, 44, 11, 71, 45], [17, 47, 21, 4, 48, 22], [9, 39, 13, 16, 40, 14],
        [3, 135, 107, 5, 136, 108], [3, 67, 41, 13, 68, 42], [15, 54, 24, 5, 55, 25], [15, 43, 15, 10, 44, 16]
    ];
    QRRSBlock.getRSBlocks = function (typeNumber, errorCorrectLevel) {
        var rsBlock = QRRSBlock.getRsBlockTable(typeNumber, errorCorrectLevel);
        if (rsBlock === undefined) throw new Error("bad rs block @ typeNumber:" + typeNumber);
        var length = rsBlock.length / 3;
        var list = [];
        for (var i = 0; i < length; i++) {
            var count = rsBlock[i * 3 + 0];
            var totalCount = rsBlock[i * 3 + 1];
            var dataCount = rsBlock[i * 3 + 2];
            for (var j = 0; j < count; j++) list.push(new QRRSBlock(totalCount, dataCount));
        }
        return list;
    };
    QRRSBlock.getRsBlockTable = function (typeNumber, errorCorrectLevel) {
        switch (errorCorrectLevel) {
            case QRErrorCorrectLevel.L: return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 0];
            case QRErrorCorrectLevel.M: return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 1];
            case QRErrorCorrectLevel.Q: return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 2];
            case QRErrorCorrectLevel.H: return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 3];
            default: return undefined;
        }
    };

    function QRBitBuffer() {
        this.buffer = [];
        this.length = 0;
    }
    QRBitBuffer.prototype = {
        get: function (index) {
            var bufIndex = Math.floor(index / 8);
            return ((this.buffer[bufIndex] >>> (7 - index % 8)) & 1) === 1;
        },
        put: function (num, length) {
            for (var i = 0; i < length; i++) {
                this.putBit(((num >>> (length - i - 1)) & 1) === 1);
            }
        },
        putBit: function (bit) {
            var bufIndex = Math.floor(this.length / 8);
            if (this.buffer.length <= bufIndex) this.buffer.push(0);
            if (bit) this.buffer[bufIndex] |= (0x80 >>> (this.length % 8));
            this.length++;
        }
    };

    function QRCodeModel(typeNumber, errorCorrectLevel) {
        this.typeNumber = typeNumber;
        this.errorCorrectLevel = errorCorrectLevel;
        this.moduleBuffer = null;
        this.isFunction = null;
        this.moduleCount = 0;
        this.dataCache = null;
        this.dataList = [];
    }
    QRCodeModel.prototype = {
        addData: function (data) {
            var newData = new QR8bitByte(data);
            this.dataList.push(newData);
            this.dataCache = null;
        },
        isDark: function (row, col) {
            if (row < 0 || this.moduleCount <= row || col < 0 || this.moduleCount <= col) {
                throw new Error(row + "," + col);
            }
            return this.moduleBuffer[row * this.moduleCount + col] === 1;
        },
        getModuleCount: function () {
            return this.moduleCount;
        },
        make: function () {
            if (this.typeNumber < 1) {
                var dataCount = this.dataList.length;
                var basePayloadBits = 0;
                for (var d = 0; d < dataCount; d++) {
                    basePayloadBits += 4 + (this.dataList[d].getLength() * 8);
                }
                var typeNumber = 1;
                for (typeNumber = 1; typeNumber < 40; typeNumber++) {
                    var rsBlockTable = QRRSBlock.getRsBlockTable(typeNumber, this.errorCorrectLevel);
                    if (rsBlockTable === undefined) {
                        throw new Error("bad rs block @ typeNumber:" + typeNumber);
                    }
                    var totalDataCount = 0;
                    for (var i = 0; i < rsBlockTable.length; i += 3) {
                        totalDataCount += rsBlockTable[i] * rsBlockTable[i + 2];
                    }
                    var totalBits = basePayloadBits;
                    for (var j = 0; j < dataCount; j++) {
                        totalBits += QRUtil.getLengthInBits(this.dataList[j].mode, typeNumber);
                    }
                    if (totalBits <= totalDataCount * 8) break;
                }
                this.typeNumber = typeNumber;
            }
            this.setupBaseMatrix();
            if (this.dataCache === null) {
                this.dataCache = QRCodeModel.createData(this.typeNumber, this.errorCorrectLevel, this.dataList);
            }
            var bestMask = this.getBestMaskPattern();
            this.setupTypeInfo(false, bestMask);
            if (this.typeNumber >= 7) this.setupTypeNumber(false);
            if (bestMask !== 7) {
                this.mapData(this.dataCache, bestMask);
            }
        },
        setupBaseMatrix: function () {
            var count = this.typeNumber * 4 + 17;
            var total = count * count;
            this.moduleCount = count;
            this.moduleBuffer = new Uint8Array(total);
            this.moduleBuffer.fill(2);
            this.setupPositionProbePattern(0, 0);
            this.setupPositionProbePattern(count - 7, 0);
            this.setupPositionProbePattern(0, count - 7);
            this.setupPositionAdjustPattern();
            this.setupTimingPattern();
            this.setupTypeInfo(true, 0);
            if (this.typeNumber >= 7) this.setupTypeNumber(true);
            var isFunction = new Uint8Array(total);
            for (var idx = 0; idx < total; idx++) {
                if (this.moduleBuffer[idx] !== 2) {
                    isFunction[idx] = 1;
                }
            }
            this.isFunction = isFunction;
        },
        makeImpl: function (test, maskPattern) {
            if (!this.moduleBuffer || this.moduleCount !== this.typeNumber * 4 + 17) {
                this.setupBaseMatrix();
            }
            this.setupTypeInfo(test, maskPattern);
            if (this.typeNumber >= 7) this.setupTypeNumber(test);
            if (this.dataCache === null) {
                this.dataCache = QRCodeModel.createData(this.typeNumber, this.errorCorrectLevel, this.dataList);
            }
            this.mapData(this.dataCache, maskPattern);
        },
        setupPositionProbePattern: function (row, col) {
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            for (var r = -1; r <= 7; r++) {
                var rr = row + r;
                if (rr <= -1 || count <= rr) continue;
                var rowOffset = rr * count;
                for (var c = -1; c <= 7; c++) {
                    var cc = col + c;
                    if (cc <= -1 || count <= cc) continue;
                    if ((0 <= r && r <= 6 && (c === 0 || c === 6)) || (0 <= c && c <= 6 && (r === 0 || r === 6)) || (2 <= r && r <= 4 && 2 <= c && c <= 4)) {
                        buffer[rowOffset + cc] = 1;
                    } else {
                        buffer[rowOffset + cc] = 0;
                    }
                }
            }
        },
        getBestMaskPattern: function () {
            var minLostPoint = 0;
            var pattern = 0;
            for (var i = 0; i < 8; i++) {
                this.mapData(this.dataCache, i);
                var lostPoint = QRUtil.getLostPoint(this);
                if (i === 0 || minLostPoint > lostPoint) {
                    minLostPoint = lostPoint;
                    pattern = i;
                }
            }
            return pattern;
        },
        setupTimingPattern: function () {
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            for (var r = 8; r < count - 8; r++) {
                var idx = r * count + 6;
                if (buffer[idx] !== 2) continue;
                buffer[idx] = (r % 2 === 0) ? 1 : 0;
            }
            var row6Offset = 6 * count;
            for (var c = 8; c < count - 8; c++) {
                var idx2 = row6Offset + c;
                if (buffer[idx2] !== 2) continue;
                buffer[idx2] = (c % 2 === 0) ? 1 : 0;
            }
        },
        setupPositionAdjustPattern: function () {
            var pos = QRUtil.getPatternPosition(this.typeNumber);
            if (!pos) return;
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            for (var i = 0; i < pos.length; i++) {
                for (var j = 0; j < pos.length; j++) {
                    var row = pos[i];
                    var col = pos[j];
                    if (buffer[row * count + col] !== 2) continue;
                    for (var r = -2; r <= 2; r++) {
                        var rowOffset = (row + r) * count;
                        for (var c = -2; c <= 2; c++) {
                            if (Math.abs(r) === 2 || Math.abs(c) === 2 || (r === 0 && c === 0)) {
                                buffer[rowOffset + col + c] = 1;
                            } else {
                                buffer[rowOffset + col + c] = 0;
                            }
                        }
                    }
                }
            }
        },
        setupTypeNumber: function (test) {
            var bits = QRUtil.getBCHTypeNumber(this.typeNumber);
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            for (var i = 0; i < 18; i++) {
                var mod = (!test && ((bits >> i) & 1) === 1) ? 1 : 0;
                var r1 = Math.floor(i / 3);
                var c1 = i % 3 + count - 8 - 3;
                buffer[r1 * count + c1] = mod;
                buffer[c1 * count + r1] = mod;
            }
        },
        setupTypeInfo: function (test, maskPattern) {
            var data = (this.errorCorrectLevel << 3) | maskPattern;
            var bits = QRUtil.getBCHTypeInfo(data);
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            for (var i = 0; i < 15; i++) {
                var mod = (!test && ((bits >> i) & 1) === 1) ? 1 : 0;
                if (i < 6) buffer[i * count + 8] = mod;
                else if (i < 8) buffer[(i + 1) * count + 8] = mod;
                else buffer[(count - 15 + i) * count + 8] = mod;

                if (i < 8) buffer[8 * count + (count - i - 1)] = mod;
                else if (i < 9) buffer[8 * count + (15 - i - 1 + 1)] = mod;
                else buffer[8 * count + (15 - i - 1)] = mod;
            }
            buffer[(count - 8) * count + 8] = test ? 0 : 1;
        },
        mapData: function (data, maskPattern) {
            var count = this.moduleCount;
            var buffer = this.moduleBuffer;
            var isFunction = this.isFunction;
            var dataLen = data.length;
            var inc = -1;
            var row = count - 1;
            var bitIndex = 7;
            var byteIndex = 0;
            for (var col = count - 1; col > 0; col -= 2) {
                if (col === 6) col--;
                while (true) {
                    var rowOffset = row * count;
                    for (var c = 0; c < 2; c++) {
                        var cc = col - c;
                        var idx = rowOffset + cc;
                        if (isFunction[idx] === 0) {
                            var dark = 0;
                            if (byteIndex < dataLen) {
                                dark = (data[byteIndex] >>> bitIndex) & 1;
                            }
                            var mask = false;
                            switch (maskPattern) {
                                case 0: mask = ((row + cc) & 1) === 0; break;
                                case 1: mask = (row & 1) === 0; break;
                                case 2: mask = (cc % 3) === 0; break;
                                case 3: mask = ((row + cc) % 3) === 0; break;
                                case 4: mask = ((((row >> 1) + ((cc / 3) | 0)) & 1) === 0); break;
                                case 5: mask = (((row * cc) & 1) + ((row * cc) % 3)) === 0; break;
                                case 6: mask = ((((row * cc) & 1) + ((row * cc) % 3)) & 1) === 0; break;
                                case 7: mask = ((((row * cc) % 3) + ((row + cc) & 1)) & 1) === 0; break;
                                default: throw new Error("bad maskPattern:" + maskPattern);
                            }
                            buffer[idx] = mask ? (dark ^ 1) : dark;
                            bitIndex--;
                            if (bitIndex === -1) {
                                byteIndex++;
                                bitIndex = 7;
                            }
                        }
                    }
                    row += inc;
                    if (row < 0 || count <= row) {
                        row -= inc;
                        inc = -inc;
                        break;
                    }
                }
            }
        }
    };

    QRCodeModel.createData = function (typeNumber, errorCorrectLevel, dataList) {
        var rsBlocks = QRRSBlock.getRSBlocks(typeNumber, errorCorrectLevel);
        var buffer = new QRBitBuffer();
        for (var i = 0; i < dataList.length; i++) {
            var data = dataList[i];
            buffer.put(data.mode, 4);
            buffer.put(data.getLength(), QRUtil.getLengthInBits(data.mode, typeNumber));
            data.write(buffer);
        }
        var totalDataCount = 0;
        for (var i = 0; i < rsBlocks.length; i++) totalDataCount += rsBlocks[i].dataCount;
        if (buffer.length + 4 <= totalDataCount * 8) buffer.put(0, 4);
        while (buffer.length % 8 !== 0) buffer.putBit(false);
        while (true) {
            if (buffer.length >= totalDataCount * 8) break;
            buffer.put(0xEC, 8);
            if (buffer.length >= totalDataCount * 8) break;
            buffer.put(0x11, 8);
        }
        return QRCodeModel.createBytes(buffer, rsBlocks);
    };

    QRCodeModel.createBytes = function (buffer, rsBlocks) {
        var offset = 0;
        var maxDcCount = 0;
        var maxEcCount = 0;
        var dcdata = new Array(rsBlocks.length);
        var ecdata = new Array(rsBlocks.length);
        for (var r = 0; r < rsBlocks.length; r++) {
            var dcCount = rsBlocks[r].dataCount;
            var ecCount = rsBlocks[r].totalCount - dcCount;
            maxDcCount = Math.max(maxDcCount, dcCount);
            maxEcCount = Math.max(maxEcCount, ecCount);
            dcdata[r] = new Array(dcCount);
            for (var i = 0; i < dcdata[r].length; i++) dcdata[r][i] = 0xff & buffer.buffer[i + offset];
            offset += dcCount;
            var rsPoly = QRUtil.getErrorCorrectPolynomial(ecCount);
            var rawPoly = new QRPolynomial(dcdata[r], rsPoly.getLength() - 1);
            var modPoly = rawPoly.mod(rsPoly);
            ecdata[r] = new Array(rsPoly.getLength() - 1);
            for (var i = 0; i < ecdata[r].length; i++) {
                var modIndex = i + modPoly.getLength() - ecdata[r].length;
                ecdata[r][i] = (modIndex >= 0) ? modPoly.get(modIndex) : 0;
            }
        }
        var totalCodeCount = 0;
        for (var i = 0; i < rsBlocks.length; i++) totalCodeCount += rsBlocks[i].totalCount;
        var data = new Array(totalCodeCount);
        var index = 0;
        for (var i = 0; i < maxDcCount; i++) {
            for (var r = 0; r < rsBlocks.length; r++) {
                if (i < dcdata[r].length) data[index++] = dcdata[r][i];
            }
        }
        for (var i = 0; i < maxEcCount; i++) {
            for (var r = 0; r < rsBlocks.length; r++) {
                if (i < ecdata[r].length) data[index++] = ecdata[r][i];
            }
        }
        return data;
    };

    // -------------------------------------------------------------
    // Live Preview Engine Controller
    // -------------------------------------------------------------
    var customLogoDataUrl = null;
    var presetLogoName = '';
    var renderTimer = null;
    var renderSequence = 0;
    var statusTimer = null;
    var lastStatusText = '';
    var PREVIEW_ERROR_CLASSES = 'alert alert-danger py-2 px-3 text-left small mb-3';
    var cachedMatrixPayload = null;
    var cachedMatrixEcc = null;
    var cachedQrModel = null;
    var cachedMatrixError = null;
    var logoImageCache = Object.create(null);
    var NON_PREVIEW_FIELDS = {
        filename: true,
        format: true,
        id_owner: true,
        csrf_token: true,
        MAX_FILE_SIZE: true
    };

    function setCustomLogoDataUrl(nextUrl) {
        if (customLogoDataUrl && customLogoDataUrl !== nextUrl && logoImageCache[customLogoDataUrl]) {
            delete logoImageCache[customLogoDataUrl];
        }
        customLogoDataUrl = nextUrl;
    }

    function setPreviewError(message) {
        var errorEl = document.getElementById('qr-preview-error');
        if (!errorEl) return;
        if (message) {
            if (errorEl.textContent !== message) {
                errorEl.className = PREVIEW_ERROR_CLASSES;
                errorEl.textContent = message;
            }
        } else if (errorEl.textContent !== '' || errorEl.className !== '') {
            errorEl.textContent = '';
            errorEl.className = '';
        }
    }

    function scheduleStatusUpdate(message) {
        if (statusTimer) clearTimeout(statusTimer);
        if (!message) {
            var statusEl = document.getElementById('qr-preview-status');
            if (statusEl && statusEl.textContent !== '') {
                statusEl.textContent = '';
            }
            lastStatusText = '';
            return;
        }
        statusTimer = setTimeout(function () {
            var statusEl = document.getElementById('qr-preview-status');
            if (!statusEl) return;
            if (lastStatusText !== message) {
                statusEl.textContent = message;
                lastStatusText = message;
            }
        }, 350);
    }

    function normalizeHexColor(raw) {
        if (!raw || typeof raw !== 'string') return null;
        var hex = raw.trim().replace(/^#/, '');
        if (/^[0-9a-fA-F]{3}$/.test(hex)) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        if (/^[0-9a-fA-F]{6}$/.test(hex)) {
            return '#' + hex.toLowerCase();
        }
        return null;
    }

    function toValidColor(color, fallback) {
        if (!color || typeof color !== 'string') return fallback;
        color = color.trim();
        if (/^[0-9a-fA-F]{3,8}$/.test(color)) {
            return '#' + color;
        }
        return color || fallback;
    }

    function hexToRgb(hex, fallback) {
        if (!hex || typeof hex !== 'string') return fallback || { r: 0, g: 0, b: 0 };
        hex = hex.replace(/^#/, '').trim();
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        if (/^[0-9a-fA-F]{6}$/.test(hex)) {
            return {
                r: parseInt(hex.substring(0, 2), 16),
                g: parseInt(hex.substring(2, 4), 16),
                b: parseInt(hex.substring(4, 6), 16)
            };
        }
        return fallback || { r: 0, g: 0, b: 0 };
    }

    function getActiveForm() {
        if ($('#dynamic_form').length) {
            return $('#dynamic_form');
        }
        if ($('#static_form').length) {
            return $('#static_form');
        }
        var activeTabPane = $('.tab-content .tab-pane.active');
        if (activeTabPane.length && activeTabPane.find('form').length) {
            return activeTabPane.find('form');
        }
        return $('form').first();
    }

    function extractFormData() {
        var $form = getActiveForm();
        var rawFg = $form.find('.input-foreground').val() || $form.find('input[name="foreground"]').val() || '#000000';
        var rawBg = $form.find('.input-background').val() || $form.find('input[name="background"]').val() || '#ffffff';
        var fg = toValidColor(rawFg, '#000000');
        var bg = toValidColor(rawBg, '#ffffff');

        var level = $form.find('.select-level').val() || $form.find('select[name="level"]').val() || 'M';
        var size = parseInt($form.find('.select-size').val() || $form.find('select[name="size"]').val() || 300, 10);
        var roundBlock = $form.find('.select-round-block').val() || $form.find('select[name="round_block"]').val() || 'margin';
        var scale = parseInt($form.find('.input-logo-scale').val() || $form.find('input[name="logo_scale"]').val() || 20, 10);
        var preset = $form.find('.input-preset-logo').val() || '';
        var logoShape = $form.find('.select-logo-shape').val() || 'circle';

        var gradientType = $form.find('.select-gradient-type').val() || 'none';
        var rawGColor = $form.find('.input-gradient-color').val() || '#007bff';
        var gradientColor = toValidColor(rawGColor, '#007bff');
        var gradientAngle = parseInt($form.find('.input-gradient-angle').val() || 45, 10);
        var gradientBalance = parseInt($form.find('.input-gradient-balance').val() || 50, 10);
        var gradientDirection = $form.find('.select-gradient-direction').val() || 'vertical';

        var customEyesEnabled = $form.find('.toggle-custom-eyes').is(':checked');
        var eyeOuter = customEyesEnabled ? toValidColor($form.find('.input-eye-outer').val(), fg) : '';
        var eyeInner = customEyesEnabled ? toValidColor($form.find('.input-eye-inner').val(), fg) : '';

        // Extract QR payload based on form fields
        var payload = 'https://example.com';
        var $activePane = $('.tab-content .tab-pane.active');
        var activeTab = $activePane.attr('id');
        var $payloadScope = $activePane.length ? $activePane : $form;

        if ($form.attr('id') === 'dynamic_form') {
            payload = $form.find('input[name="link"]').val() || 'https://example.com/dynamic-preview';
        } else if (activeTab === 'text') {
            payload = $payloadScope.find('textarea[name="text"]').val() || 'Sample Text Preview';
        } else if (activeTab === 'email') {
            var email = $payloadScope.find('input[name="email"]').val() || 'user@example.com';
            var sub = $payloadScope.find('input[name="subject"]').val() || '';
            var body = $payloadScope.find('textarea[name="message"]').val() || '';
            payload = 'MATMSG:TO:' + email + ';SUB:' + sub + ';BODY:' + body + ';;';
        } else if (activeTab === 'phone') {
            var cc = $payloadScope.find('select[name="country_code"]').val() || '+1';
            var num = $payloadScope.find('input[name="phone_number"]').val() || '5550199';
            payload = 'TEL:' + cc + num;
        } else if (activeTab === 'sms') {
            var cc = $payloadScope.find('select[name="country_code"]').val() || '+1';
            var num = $payloadScope.find('input[name="phone_number"]').val() || '5550199';
            var msg = $payloadScope.find('textarea[name="message"]').val() || '';
            payload = 'SMSTO:' + cc + num + ':' + msg;
        } else if (activeTab === 'whatsapp') {
            var cc = ($payloadScope.find('select[name="country_code"]').val() || '').replace('+', '');
            var num = $payloadScope.find('input[name="phone_number"]').val() || '';
            var msg = $payloadScope.find('textarea[name="message"]').val() || '';
            payload = 'https://wa.me/' + cc + num + (msg ? '?text=' + encodeURIComponent(msg) : '');
        } else if (activeTab === 'telegram') {
            var user = ($payloadScope.find('input[name="username"]').val() || 'telegram_user').replace('@', '');
            var msg = $payloadScope.find('textarea[name="message"]').val() || '';
            payload = 'https://t.me/' + user + (msg ? '?text=' + encodeURIComponent(msg) : '');
        } else if (activeTab === 'social') {
            var plat = $payloadScope.find('select[name="platform"]').val() || 'instagram';
            var usr = ($payloadScope.find('input[name="username"]').val() || 'username').replace('@', '');
            var curl = $payloadScope.find('input[name="custom_url"]').val() || '';
            if (curl) payload = curl;
            else if (plat === 'youtube') payload = 'https://youtube.com/@' + usr;
            else if (plat === 'instagram') payload = 'https://instagram.com/' + usr;
            else if (plat === 'twitter') payload = 'https://x.com/' + usr;
            else if (plat === 'linkedin') payload = 'https://linkedin.com/in/' + usr;
            else if (plat === 'tiktok') payload = 'https://tiktok.com/@' + usr;
        } else if (activeTab === 'wifi') {
            var ssid = $payloadScope.find('input[name="ssid"]').val() || 'MyNetwork';
            var pwd = $payloadScope.find('input[name="password"]').val() || '';
            var enc = $payloadScope.find('select[name="encryption"]').val() || 'WPA';
            var escapeWifi = function(s) { return String(s).replace(/([\\;:,\"])/g, '\\$1'); };
            payload = 'WIFI:T:' + enc + ';S:' + escapeWifi(ssid) + ';P:' + escapeWifi(pwd) + ';;';
        } else if (activeTab === 'crypto') {
            var cur = $payloadScope.find('select[name="currency"]').val() || 'ethereum';
            var addr = $payloadScope.find('input[name="address"]').val() || '0x71C...';
            payload = cur + ':' + addr;
        } else if (activeTab === 'sepa') {
            var iban = ($payloadScope.find('input[name="iban"]').val() || 'DE89370400440532013000').replace(/\s+/g, '');
            var name = $payloadScope.find('input[name="name"]').val() || 'Beneficiary';
            payload = 'BCD\n002\n1\nSCT\n\n' + name + '\n' + iban + '\nEUR10.00\n\nInvoice';
        } else if (activeTab === 'pix') {
            var pixk = $payloadScope.find('input[name="pix_key"]').val() || 'pix@example.com';
            payload = '00020126360014br.gov.bcb.pix0114' + pixk + '5204000053039865802BR5911RECEIVER6009SAOPAULO62070503***6304';
        } else if (activeTab === 'meeting') {
            var mid = $payloadScope.find('input[name="meeting_id"]').val() || '123456789';
            var murl = $payloadScope.find('input[name="url"]').val() || '';
            payload = murl || ('https://zoom.us/j/' + mid);
        } else if (activeTab === 'mecard') {
            var mname = $payloadScope.find('input[name="name"]').val() || 'Doe, John';
            payload = 'MECARD:N:' + mname + ';;';
        } else if (activeTab === 'medical') {
            var medName = $payloadScope.find('input[name="name"]').val() || 'Emergency Contact';
            payload = 'EMERGENCY MEDICAL ID\nName: ' + medName;
        } else if (activeTab === 'bookmark') {
            payload = $payloadScope.find('input[name="url"]').val() || 'https://example.com';
        } else if (activeTab === 'bitcoin') {
            var btcAddr = $payloadScope.find('input[name="address"]').val() || '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa';
            payload = 'bitcoin:' + btcAddr;
        } else {
            var firstInput = $payloadScope.find('input[type="text"]:visible, input[type="url"]:visible, textarea:visible').not('.input-foreground, .input-background, .input-filename, .input-gradient-color, .input-eye-outer, .input-eye-inner').first();
            if (firstInput.length && firstInput.val()) {
                payload = firstInput.val();
            }
        }

        return {
            foreground: fg,
            background: bg,
            level: level,
            size: size,
            roundBlock: roundBlock,
            logoScale: scale,
            logoShape: logoShape,
            presetLogo: preset,
            gradientType: gradientType,
            gradientColor: gradientColor,
            gradientAngle: gradientAngle,
            gradientBalance: gradientBalance,
            gradientDirection: gradientDirection,
            customEyesEnabled: customEyesEnabled,
            eyeOuter: eyeOuter,
            eyeInner: eyeInner,
            payload: payload
        };
    }

    // Helper to determine whether a module is in outer eye, inner eye, or body
    function getModuleEyeRole(r, c, N) {
        var isTL = (r < 7 && c < 7);
        var isTR = (r < 7 && c >= N - 7);
        var isBL = (r >= N - 7 && c < 7);
        if (!isTL && !isTR && !isBL) return 'body';

        var lr = (r < 7) ? r : (r - (N - 7));
        var lc = (c < 7) ? c : (c - (N - 7));

        if (lr === 0 || lr === 6 || lc === 0 || lc === 6) return 'outer';
        if (lr >= 2 && lr <= 4 && lc >= 2 && lc <= 4) return 'inner';
        return 'body';
    }

    function renderCanvas() {
        var canvas = document.getElementById('qr-preview-canvas');
        if (!canvas) return;
        var ctx = canvas.getContext('2d');
        var data = extractFormData();
        renderSequence++;
        var currentSequence = renderSequence;

        // Update live info labels
        $('#preview-size-label').text(data.size + ' x ' + data.size + ' px');
        var eccName = { L: 'Low (7%)', M: 'Medium (15%)', Q: 'High (25%)', H: 'Best (30%)' };
        $('#preview-ecc-label').text(eccName[data.level] || data.level);

        if (data.gradientType !== 'none') {
            $('#preview-fg-hex').text(data.foreground + ' → ' + data.gradientColor + ' (' + data.gradientAngle + '°, ' + data.gradientBalance + '%)');
            $('#preview-fg-swatch').css('background', 'linear-gradient(' + data.gradientAngle + 'deg, ' + data.foreground + ', ' + data.gradientColor + ')');
        } else {
            $('#preview-fg-hex').text(data.foreground);
            $('#preview-fg-swatch').css('background', data.foreground);
        }

        $('#preview-bg-hex').text(data.background);
        $('#preview-bg-swatch').css('background', data.background);
        var blockStyleNames = {
            margin: 'Square (Standard)',
            shrink: 'Dots / Circles',
            dots: 'Dots / Circles',
            rounded: 'Rounded Modules',
            none: 'Square (Compact)',
            enlarge: 'Square (Enlarged)'
        };
        $('#preview-block-label').text(blockStyleNames[data.roundBlock] || 'Square (Standard)');

        if ($('#dynamic_form').length) {
            $('#preview-data-label').html('<span class="badge badge-warning text-dark mr-1">Target</span> ' + $('<div>').text(data.payload).html());
        } else {
            $('#preview-data-label').text(data.payload);
        }

        var emblemLabel = 'None';
        var shapeName = { circle: 'Round', rounded: 'Rounded', square: 'Square', none: 'Transparent' }[data.logoShape] || 'Round';
        if (customLogoDataUrl) {
            emblemLabel = 'Custom File (' + shapeName + ', ' + data.logoScale + '%)';
        } else if (presetLogoName) {
            emblemLabel = presetLogoName.charAt(0).toUpperCase() + presetLogoName.slice(1) + ' (' + shapeName + ', ' + data.logoScale + '%)';
        }
        $('#preview-logo-label').text(emblemLabel);

        // Map ECC level (elevate if emblem is present)
        var eccMapping = {
            L: QRErrorCorrectLevel.L,
            M: QRErrorCorrectLevel.M,
            Q: QRErrorCorrectLevel.Q,
            H: QRErrorCorrectLevel.H
        };
        var ecc = eccMapping[data.level] !== undefined ? eccMapping[data.level] : QRErrorCorrectLevel.M;
        if (customLogoDataUrl || presetLogoName) {
            ecc = QRErrorCorrectLevel.H;
        }

        var canvasSize = 240; // High resolution display
        canvas.width = canvasSize;
        canvas.height = canvasSize;

        // Generate or reuse cached matrix keyed by (payload, effective ecc)
        var qr = null;
        var matrixError = null;
        if (
            cachedMatrixPayload === data.payload &&
            cachedMatrixEcc === ecc &&
            (cachedQrModel !== null || cachedMatrixError !== null)
        ) {
            qr = cachedQrModel;
            matrixError = cachedMatrixError;
        } else {
            try {
                qr = new QRCodeModel(0, ecc);
                qr.addData(data.payload);
                qr.make();
                cachedMatrixPayload = data.payload;
                cachedMatrixEcc = ecc;
                cachedQrModel = qr;
                cachedMatrixError = null;
            } catch (e) {
                matrixError = e;
                cachedMatrixPayload = data.payload;
                cachedMatrixEcc = ecc;
                cachedQrModel = null;
                cachedMatrixError = e;
            }
        }

        if (matrixError) {
            // Oversized or unsupported payload: do not truncate data to avoid misleading QR preview
            var errorMessage = 'Payload exceeds preview size. Full QR generated on submit.';
            canvas.dataset.hasError = 'true';
            canvas.setAttribute('aria-label', 'Live QR code preview unavailable: ' + errorMessage);
            setPreviewError(errorMessage);
            scheduleStatusUpdate('');
            ctx.fillStyle = data.background;
            ctx.fillRect(0, 0, canvasSize, canvasSize);
            ctx.fillStyle = data.foreground;
            ctx.font = 'bold 12px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('Payload exceeds preview size', canvasSize / 2, (canvasSize / 2) - 10);
            ctx.font = '11px sans-serif';
            ctx.fillText('Full QR generated on submit', canvasSize / 2, (canvasSize / 2) + 12);
            $('#btn-download-preview').prop('disabled', true);
            return;
        }

        delete canvas.dataset.hasError;
        $('#btn-download-preview').prop('disabled', false);
        setPreviewError('');
        var eccLabel = eccName[data.level] || data.level;
        var blockLabel = blockStyleNames[data.roundBlock] || 'Square (Standard)';
        var payloadSummary = data.payload.length > 80 ? data.payload.slice(0, 77) + '...' : data.payload;
        canvas.setAttribute(
            'aria-label',
            'Live QR code preview for ' + payloadSummary + ', ' + data.size + ' by ' + data.size + ' pixels, error correction ' + eccLabel + ', emblem ' + emblemLabel
        );
        scheduleStatusUpdate(
            'QR preview updated for ' + payloadSummary + ', ' + data.size + ' by ' + data.size + ' pixels, error correction ' + eccLabel + ', style ' + blockLabel + ', emblem ' + emblemLabel + '.'
        );

        var moduleCount = qr.getModuleCount();

        // Background
        ctx.fillStyle = data.background;
        ctx.fillRect(0, 0, canvasSize, canvasSize);

        var margin = 14;
        var drawSize = canvasSize - (margin * 2);
        var moduleSize = drawSize / moduleCount;

        // Compute Body Gradient or Solid FillStyle
        var bodyFillStyle = data.foreground;
        if (data.gradientType === 'linear') {
            try {
                var rad = (data.gradientAngle) * (Math.PI / 180);
                var ux = Math.cos(rad);
                var uy = Math.sin(rad);
                var L = (drawSize / 2) * (Math.abs(ux) + Math.abs(uy));
                var cx = margin + (drawSize / 2);
                var cy = margin + (drawSize / 2);
                var x0 = cx - ux * L;
                var y0 = cy - uy * L;
                var x1 = cx + ux * L;
                var y1 = cy + uy * L;

                var grad = ctx.createLinearGradient(x0, y0, x1, y1);
                var tMid = Math.max(0.1, Math.min(0.9, data.gradientBalance / 100));

                var c1 = hexToRgb(data.foreground, { r: 0, g: 0, b: 0 });
                var c2 = hexToRgb(data.gradientColor, { r: 0, g: 123, b: 255 });
                var midR = Math.round((c1.r + c2.r) / 2);
                var midG = Math.round((c1.g + c2.g) / 2);
                var midB = Math.round((c1.b + c2.b) / 2);
                var midColor = 'rgb(' + midR + ',' + midG + ',' + midB + ')';

                grad.addColorStop(0, data.foreground);
                grad.addColorStop(tMid, midColor);
                grad.addColorStop(1, data.gradientColor);
                bodyFillStyle = grad;
            } catch (e) {
                bodyFillStyle = data.foreground;
            }
        } else if (data.gradientType === 'radial') {
            try {
                var cx = margin + (drawSize / 2);
                var cy = margin + (drawSize / 2);
                var rGrad = ctx.createRadialGradient(cx, cy, 0, cx, cy, drawSize / 1.3);
                var tMid = Math.max(0.1, Math.min(0.9, data.gradientBalance / 100));

                var c1 = hexToRgb(data.foreground, { r: 0, g: 0, b: 0 });
                var c2 = hexToRgb(data.gradientColor, { r: 0, g: 123, b: 255 });
                var midR = Math.round((c1.r + c2.r) / 2);
                var midG = Math.round((c1.g + c2.g) / 2);
                var midB = Math.round((c1.b + c2.b) / 2);
                var midColor = 'rgb(' + midR + ',' + midG + ',' + midB + ')';

                rGrad.addColorStop(0, data.foreground);
                rGrad.addColorStop(tMid, midColor);
                rGrad.addColorStop(1, data.gradientColor);
                bodyFillStyle = rGrad;
            } catch (e) {
                bodyFillStyle = data.foreground;
            }
        }

        // Draw Modules with Batched Paths Grouped by Fill Style
        var roundBlock = data.roundBlock;
        var isDots = (roundBlock === 'shrink' || roundBlock === 'dots');
        var isRounded = (roundBlock === 'rounded');
        var isEnlarge = (roundBlock === 'enlarge');
        var useRoundRect = isRounded && typeof ctx.roundRect === 'function';
        var useBatchedRect = !isDots && !useRoundRect && typeof ctx.rect === 'function';
        var halfModule = moduleSize / 2;
        var dotRadius = moduleSize * 0.42;
        var twoPi = Math.PI * 2;
        var roundedRad = Math.max(2, Math.round(moduleSize * 0.28));
        var roundedSize = moduleSize - 0.6;
        var enlargeSize = moduleSize + 0.6;

        function drawModuleBatch(fillStyle, coords) {
            if (coords.length === 0) return;
            ctx.fillStyle = fillStyle;
            if (isDots) {
                ctx.beginPath();
                for (var i = 0; i < coords.length; i += 2) {
                    var cx = coords[i] + halfModule;
                    var cy = coords[i + 1] + halfModule;
                    ctx.moveTo(cx + dotRadius, cy);
                    ctx.arc(cx, cy, dotRadius, 0, twoPi);
                }
                ctx.fill();
            } else if (useRoundRect) {
                ctx.beginPath();
                for (var i = 0; i < coords.length; i += 2) {
                    ctx.roundRect(coords[i] + 0.3, coords[i + 1] + 0.3, roundedSize, roundedSize, roundedRad);
                }
                ctx.fill();
            } else if (useBatchedRect) {
                ctx.beginPath();
                if (isEnlarge) {
                    for (var i = 0; i < coords.length; i += 2) {
                        ctx.rect(coords[i] - 0.3, coords[i + 1] - 0.3, enlargeSize, enlargeSize);
                    }
                } else {
                    for (var i = 0; i < coords.length; i += 2) {
                        ctx.rect(coords[i], coords[i + 1], moduleSize, moduleSize);
                    }
                }
                ctx.fill();
            } else if (isEnlarge) {
                for (var i = 0; i < coords.length; i += 2) {
                    ctx.fillRect(coords[i] - 0.3, coords[i + 1] - 0.3, enlargeSize, enlargeSize);
                }
            } else {
                for (var i = 0; i < coords.length; i += 2) {
                    ctx.fillRect(coords[i], coords[i + 1], moduleSize, moduleSize);
                }
            }
        }

        var hasCustomEyes = data.customEyesEnabled && (data.eyeOuter || data.eyeInner);
        var bodyCoords = [];
        var eyeOuterCoords = hasCustomEyes ? [] : null;
        var eyeInnerCoords = hasCustomEyes ? [] : null;
        var moduleBuffer = qr.moduleBuffer;

        for (var row = 0; row < moduleCount; row++) {
            var y = margin + row * moduleSize;
            var rowOffset = row * moduleCount;
            for (var col = 0; col < moduleCount; col++) {
                var dark = moduleBuffer ? (moduleBuffer[rowOffset + col] === 1) : qr.isDark(row, col);
                if (!dark) continue;
                var x = margin + col * moduleSize;
                if (hasCustomEyes) {
                    var eyeRole = getModuleEyeRole(row, col, moduleCount);
                    if (eyeRole === 'outer' && data.eyeOuter) {
                        eyeOuterCoords.push(x, y);
                    } else if (eyeRole === 'inner' && data.eyeInner) {
                        eyeInnerCoords.push(x, y);
                    } else {
                        bodyCoords.push(x, y);
                    }
                } else {
                    bodyCoords.push(x, y);
                }
            }
        }

        drawModuleBatch(bodyFillStyle, bodyCoords);
        if (hasCustomEyes) {
            if (data.eyeOuter) drawModuleBatch(data.eyeOuter, eyeOuterCoords);
            if (data.eyeInner) drawModuleBatch(data.eyeInner, eyeInnerCoords);
        }

        // Draw Center Emblem / Logo if active
        var presetVersion = window.__qrAssetVersion || '1.0';
        var logoSource = customLogoDataUrl || (presetLogoName ? 'dist/img/presets/' + presetLogoName + '.svg?v=' + presetVersion : null);
        if (logoSource) {
            var drawLogo = function (img) {
                var logoPixelSize = Math.round(canvasSize * (data.logoScale / 100));
                var logoX = (canvasSize - logoPixelSize) / 2;
                var logoY = (canvasSize - logoPixelSize) / 2;
                var punchoutPadding = Math.max(4, Math.round(moduleSize * 0.8));

                // Punchout Shape Background
                if (data.logoShape !== 'none') {
                    ctx.fillStyle = data.background;
                    ctx.beginPath();

                    if (data.logoShape === 'circle') {
                        var radius = (logoPixelSize / 2) + punchoutPadding;
                        ctx.arc(canvasSize / 2, canvasSize / 2, radius, 0, Math.PI * 2);
                        ctx.fill();
                    } else if (data.logoShape === 'rounded') {
                        var punchX = logoX - punchoutPadding;
                        var punchY = logoY - punchoutPadding;
                        var punchDim = logoPixelSize + (punchoutPadding * 2);
                        if (ctx.roundRect) {
                            ctx.roundRect(punchX, punchY, punchDim, punchDim, 8);
                        } else {
                            ctx.fillRect(punchX, punchY, punchDim, punchDim);
                        }
                        ctx.fill();
                    } else if (data.logoShape === 'square') {
                        var punchX = logoX - punchoutPadding;
                        var punchY = logoY - punchoutPadding;
                        var punchDim = logoPixelSize + (punchoutPadding * 2);
                        ctx.fillRect(punchX, punchY, punchDim, punchDim);
                    }
                }

                // Draw Emblem Image
                ctx.drawImage(img, logoX, logoY, logoPixelSize, logoPixelSize);
            };

            var cachedLogoImg = logoImageCache[logoSource];
            if (cachedLogoImg && cachedLogoImg.complete && cachedLogoImg.naturalWidth === 0) {
                delete logoImageCache[logoSource];
                cachedLogoImg = null;
            }

            if (cachedLogoImg && cachedLogoImg.complete && cachedLogoImg.naturalWidth > 0) {
                drawLogo(cachedLogoImg);
            } else {
                var logoImg = cachedLogoImg || new Image();
                if (!cachedLogoImg) {
                    logoImg.crossOrigin = 'anonymous';
                    logoImageCache[logoSource] = logoImg;
                }
                logoImg.onload = function () {
                    if (currentSequence !== renderSequence) {
                        return;
                    }
                    drawLogo(logoImg);
                };
                logoImg.onerror = function () {
                    if (logoImageCache[logoSource] === logoImg) {
                        delete logoImageCache[logoSource];
                    }
                };
                if (!cachedLogoImg) {
                    logoImg.src = logoSource;
                }
            }
        }
    }

    function scheduleRender() {
        if (renderTimer) clearTimeout(renderTimer);
        renderTimer = setTimeout(renderCanvas, 60);
    }

    // Toggle gradient & eye marker subfields visibility
    window.updateQrGradientVisibility = function () {
        $('.select-gradient-type').each(function () {
            var $select = $(this);
            var $card = $select.closest('.card-body');
            var val = $select.val();
            if (val === 'linear') {
                $card.find('.gradient-color-group').show();
                $card.find('.gradient-rotation-group').show();
                $card.find('.gradient-balance-group').show();
                $card.find('.gradient-direction-group').hide();
            } else if (val === 'radial') {
                $card.find('.gradient-color-group').show();
                $card.find('.gradient-rotation-group').hide();
                $card.find('.gradient-balance-group').show();
                $card.find('.gradient-direction-group').hide();
            } else {
                $card.find('.gradient-color-group').hide();
                $card.find('.gradient-rotation-group').hide();
                $card.find('.gradient-balance-group').hide();
                $card.find('.gradient-direction-group').hide();
            }
        });

        $('.toggle-custom-eyes').each(function () {
            var $chk = $(this);
            var $card = $chk.closest('.card-body');
            if ($chk.is(':checked')) {
                $card.find('.custom-eyes-group').css('display', 'flex');
            } else {
                $card.find('.custom-eyes-group').hide();
            }
        });

        if (typeof scheduleRender === 'function') {
            scheduleRender();
        }
    };

    // Bind event listeners
    $(document).ready(function () {
        if (!$('#qr-preview-canvas').length) return;

        function syncTogglePressedState($buttons, $activeButton) {
            $buttons.removeClass('active').attr('aria-pressed', 'false');
            if ($activeButton && $activeButton.length) {
                $activeButton.addClass('active').attr('aria-pressed', 'true');
            }
        }

        function syncRangeAriaValueText($input, unit) {
            if (!$input || !$input.length) return;
            var val = $input.val();
            $input.attr('aria-valuetext', val + ' ' + unit);
        }

        // Ensure initial aria-pressed matches .active on toggle buttons
        $('.btn-quick-angle, .btn-preset-logo').each(function () {
            $(this).attr('aria-pressed', $(this).hasClass('active') ? 'true' : 'false');
        });

        function getLogoErrorElement($input) {
            var targetId = $input.attr('data-error-target');
            if (targetId) {
                var el = document.getElementById(targetId);
                if (el) return $(el);
            }
            return $input.closest('.col-12, .form-group').find('.logo-file-error').first();
        }

        function setLogoFileError($input, message) {
            var $errorEl = getLogoErrorElement($input);
            var errorId = $errorEl.attr('id');
            if ($errorEl.length) {
                $errorEl.text(message);
            }
            $input.addClass('is-invalid').attr('aria-invalid', 'true');
            if (errorId) {
                var existing = ($input.attr('aria-describedby') || '').trim();
                var tokens = existing ? existing.split(/\s+/) : [];
                if (tokens.indexOf(errorId) === -1) {
                    tokens.push(errorId);
                    $input.attr('aria-describedby', tokens.join(' '));
                }
            }
            if ($input.length && typeof $input[0].focus === 'function') {
                $input[0].focus();
            }
        }

        function clearLogoFileError($input) {
            if (!$input || !$input.length) return;
            var list = typeof $input.each === 'function' ? $input : [$input[0]];
            for (var i = 0; i < list.length; i++) {
                var $el = list[i] === $input[0] && typeof $input.each !== 'function' ? $input : $(list[i]);
                var $errorEl = getLogoErrorElement($el);
                var errorId = $errorEl.attr('id');
                if ($errorEl.length) {
                    $errorEl.text('');
                }
                $el.removeClass('is-invalid').removeAttr('aria-invalid');
                if (errorId) {
                    var existing = ($el.attr('aria-describedby') || '').trim();
                    if (existing) {
                        var tokens = existing.split(/\s+/).filter(function (t) {
                            return t && t !== errorId;
                        });
                        if (tokens.length) {
                            $el.attr('aria-describedby', tokens.join(' '));
                        } else {
                            $el.removeAttr('aria-describedby');
                        }
                    }
                }
            }
        }

        // Ensure initial aria-valuetext and restored display badges match current slider/preset values
        var initialPresetLogo = ($('.input-preset-logo').first().val() || '').trim();
        if (initialPresetLogo) {
            presetLogoName = initialPresetLogo;
        }
        $('.input-logo-scale').each(function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'percent');
            $(this).closest('form').find('.logo-scale-value').text(val + '%');
        });
        $('.input-gradient-angle').each(function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'degrees');
            var $card = $(this).closest('.card-body');
            $card.find('.gradient-angle-val').text(val + '°');
            syncTogglePressedState(
                $card.find('.btn-quick-angle'),
                $card.find('.btn-quick-angle[data-angle="' + val + '"]')
            );
        });
        $('.input-gradient-balance').each(function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'percent');
            $(this).closest('.card-body').find('.gradient-balance-val').text(val + '%');
        });
        $('.my-colorpicker2 input[type="text"]').each(function () {
            var normalized = normalizeHexColor($(this).val());
            if (normalized) {
                $(this).closest('.my-colorpicker2').find('input[type="color"]').val(normalized);
            }
        });

        // Custom File Input
        $(document).on('change', '.input-logo-file', function (e) {
            var $input = $(this);
            var file = e.target.files && e.target.files[0];
            if (file) {
                if (file.size > 5 * 1024 * 1024) {
                    $input.val('');
                    $input.next('.custom-file-label').text('Choose image...');
                    setLogoFileError($input, 'The selected logo file exceeds the maximum allowed size of 5MB.');
                    return;
                }
                var allowedMimes = ['image/png', 'image/jpeg', 'image/webp'];
                var allowedExts = ['png', 'jpg', 'jpeg', 'webp'];
                var fileMime = (file.type || '').toLowerCase();
                var fileExt = (file.name && file.name.indexOf('.') !== -1)
                    ? file.name.split('.').pop().toLowerCase()
                    : '';
                var mimeInvalid = fileMime !== ''
                    ? allowedMimes.indexOf(fileMime) === -1
                    : (fileExt !== '' && allowedExts.indexOf(fileExt) === -1);
                if (mimeInvalid) {
                    $input.val('');
                    $input.next('.custom-file-label').text('Choose image...');
                    setLogoFileError($input, 'The selected logo must be a PNG, JPG, or WebP image.');
                    return;
                }
                clearLogoFileError($input);
                var reader = new FileReader();
                reader.onload = function (ev) {
                    setCustomLogoDataUrl(ev.target.result);
                    presetLogoName = '';
                    syncTogglePressedState($('.btn-preset-logo'), $('.btn-preset-logo[data-preset=""]'));
                    $('.input-preset-logo').val('');
                    $('.select-level').val('H');
                    scheduleRender();
                };
                reader.readAsDataURL(file);
                $input.next('.custom-file-label').text(file.name);
            } else {
                clearLogoFileError($input);
            }
        });

        // Preset Logo Buttons
        $(document).on('click', '.btn-preset-logo', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var preset = $(this).attr('data-preset');
            var $group = $(this).closest('.preset-logo-group');
            syncTogglePressedState($group.find('.btn-preset-logo'), $(this));

            var $form = $(this).closest('form');
            $form.find('.input-preset-logo').val(preset);
            presetLogoName = preset;
            setCustomLogoDataUrl(null);
            var $logoInputs = $form.find('.input-logo-file');
            $logoInputs.val('');
            clearLogoFileError($logoInputs);
            $form.find('.custom-file-label').text('Choose image...');

            if (preset) {
                $form.find('.select-level').val('H');
            }
            scheduleRender();
        });

        // Logo Scale Slider
        $(document).on('input change', '.input-logo-scale', function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'percent');
            $(this).closest('form').find('.logo-scale-value').text(val + '%');
            scheduleRender();
        });

        // Gradient Rotation Angle Slider
        $(document).on('input change', '.input-gradient-angle', function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'degrees');
            var $card = $(this).closest('.card-body');
            $card.find('.gradient-angle-val').text(val + '°');
            syncTogglePressedState(
                $card.find('.btn-quick-angle'),
                $card.find('.btn-quick-angle[data-angle="' + val + '"]')
            );
            scheduleRender();
        });

        // Gradient Quick Angle Buttons
        $(document).on('click', '.btn-quick-angle', function (e) {
            e.preventDefault();
            var angle = $(this).data('angle');
            var $card = $(this).closest('.card-body');
            $card.find('.input-gradient-angle').val(angle).trigger('change');
        });

        // Gradient Balance Slider
        $(document).on('input change', '.input-gradient-balance', function () {
            var val = $(this).val();
            syncRangeAriaValueText($(this), 'percent');
            var $card = $(this).closest('.card-body');
            $card.find('.gradient-balance-val').text(val + '%');
            scheduleRender();
        });

        // Gradient & Custom Eyes switches
        $(document).on('change input', '.select-gradient-type, .toggle-custom-eyes', function () {
            window.updateQrGradientVisibility();
        });

        // Custom eye label click
        $(document).on('click', '.toggle-custom-eyes-label', function () {
            setTimeout(window.updateQrGradientVisibility, 20);
        });

        // Hex text input changes: validate/normalize and sync paired native color input
        $(document).on('input change', '.my-colorpicker2 input[type="text"]', function (event) {
            var normalized = normalizeHexColor($(this).val());
            if (normalized) {
                $(this).closest('.my-colorpicker2').find('input[type="color"]').val(normalized);
                if (event.type === 'change' && $(this).val() !== normalized) {
                    $(this).val(normalized);
                }
            }
            scheduleRender();
        });

        // Inputs & Selects generic listener scoped to QR preview forms
        $('#dynamic_form, #static_form').on('input change', 'input, textarea, select', function () {
            var fieldName = this.name || '';
            if (NON_PREVIEW_FIELDS[fieldName] || $(this).hasClass('input-logo-file')) {
                return;
            }
            scheduleRender();
        });

        // Native color swatch changes: sync paired hex text input
        $(document).on('input change', '.my-colorpicker2 input[type="color"]', function () {
            var colorVal = normalizeHexColor($(this).val());
            if (colorVal) {
                $(this).closest('.my-colorpicker2').find('input[type="text"]').val(colorVal);
            }
            scheduleRender();
        });

        // Tab changes
        $('a[data-toggle="pill"]').on('shown.bs.tab', function () {
            window.updateQrGradientVisibility();
            scheduleRender();
        });

        // Download Preview button
        $('#btn-download-preview').on('click', function () {
            var canvas = document.getElementById('qr-preview-canvas');
            if (!canvas || canvas.dataset.hasError === 'true') return;
            var dataUrl = canvas.toDataURL('image/png');
            var link = document.createElement('a');
            var fn = ($('.input-filename').val() || 'qr_preview').trim().replace(/[^a-zA-Z0-9_\-]/g, '_');
            link.download = fn + '_preview.png';
            link.href = dataUrl;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });

        // Initial setup
        window.updateQrGradientVisibility();
        scheduleRender();
    });

})(window, document, jQuery);
