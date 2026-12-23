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

    // -------------------------------------------------------------
    // Static QR Payload Builders (parity with StaticQrcode.php)
    // -------------------------------------------------------------
    function phpRawUrlEncode(str) {
        return encodeURIComponent(String(str == null ? '' : str)).replace(/[!'()*]/g, function (c) {
            return '%' + c.charCodeAt(0).toString(16).toUpperCase();
        });
    }

    function phpUrlEncode(str) {
        return phpRawUrlEncode(str).replace(/%20/g, '+').replace(/~/g, '%7E');
    }

    function phpHttpBuildQuery(obj) {
        var parts = [];
        var keys = Object.keys(obj);
        for (var i = 0; i < keys.length; i++) {
            var k = keys[i];
            var v = obj[k];
            if (v === undefined || v === null) continue;
            parts.push(phpUrlEncode(k) + '=' + phpUrlEncode(v));
        }
        return parts.join('&');
    }

    function isValidEmail(email) {
        var str = String(email || '').trim();
        if (!str || str.length > 254) return false;
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(str) && str.indexOf('..') === -1;
    }

    function isValidHttpUrl(url) {
        var str = String(url || '').trim();
        if (!str) return false;
        if (typeof URL !== 'undefined') {
            try {
                var parsed = new URL(str);
                return (parsed.protocol === 'http:' || parsed.protocol === 'https:') && Boolean(parsed.hostname);
            } catch (e) {
                return false;
            }
        }
        return /^https?:\/\/[^\s/$.?#].[^\s]*$/i.test(str);
    }

    function escapeEmailMatmsg(val) {
        return String(val == null ? '' : val).replace(/([;:\\])/g, '\\$1');
    }

    function escapeWifi(val) {
        return String(val == null ? '' : val).replace(/([;:"\\,])/g, '\\$1');
    }

    function escapeMecard(val, escapeComma) {
        var str = String(val == null ? '' : val)
            .replace(/\\/g, '\\\\')
            .replace(/;/g, '\\;')
            .replace(/:/g, '\\:');
        if (escapeComma !== false) {
            str = str.replace(/,/g, '\\,');
        }
        return str;
    }

    function cleanVcardProp(val) {
        return String(val == null ? '' : val).replace(/[\r\n]/g, '');
    }

    function cleanVcardMultiline(val) {
        return String(val == null ? '' : val)
            .replace(/\\/g, '\\\\')
            .replace(/\r\n|\r|\n/g, '\\n');
    }

    function escapeIcsString(val) {
        return String(val == null ? '' : val)
            .replace(/\\/g, '\\\\')
            .replace(/([,;])/g, '\\$1')
            .replace(/\r\n|\r|\n/g, '\\n');
    }

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function formatIcsUtcTimestamp(date) {
        return String(date.getUTCFullYear()) +
            pad2(date.getUTCMonth() + 1) +
            pad2(date.getUTCDate()) + 'T' +
            pad2(date.getUTCHours()) +
            pad2(date.getUTCMinutes()) +
            pad2(date.getUTCSeconds()) + 'Z';
    }

    function parseDateTimeInTimeZoneToUtc(input, timeZone) {
        var str = String(input || '').trim();
        if (!str) return null;
        var tz = (timeZone && String(timeZone).trim()) ? String(timeZone).trim() : 'Europe/Berlin';
        var m = str.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?(?:\s*([AP]M))?$/i);
        if (!m) {
            var fallback = new Date(str);
            return isNaN(fallback.getTime()) ? null : fallback;
        }
        var y = parseInt(m[1], 10);
        var mo = parseInt(m[2], 10);
        var d = parseInt(m[3], 10);
        var h = parseInt(m[4], 10);
        var mi = parseInt(m[5], 10);
        var s = m[6] ? parseInt(m[6], 10) : 0;
        if (m[7]) {
            var ampm = m[7].toUpperCase();
            if (ampm === 'PM' && h < 12) h += 12;
            if (ampm === 'AM' && h === 12) h = 0;
        }
        var guessMs = Date.UTC(y, mo - 1, d, h, mi, s);
        if (typeof Intl === 'undefined' || !Intl.DateTimeFormat) {
            return new Date(guessMs);
        }
        try {
            var dtf = new Intl.DateTimeFormat('en-US', {
                timeZone: tz,
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23'
            });
            var getOffsetMs = function (utcMs) {
                var parts = dtf.formatToParts(new Date(utcMs));
                var map = {};
                for (var i = 0; i < parts.length; i++) {
                    map[parts[i].type] = parts[i].value;
                }
                var asUtc = Date.UTC(
                    parseInt(map.year, 10),
                    parseInt(map.month, 10) - 1,
                    parseInt(map.day, 10),
                    parseInt(map.hour, 10) % 24,
                    parseInt(map.minute, 10),
                    parseInt(map.second, 10)
                );
                return asUtc - utcMs;
            };
            var offset1 = getOffsetMs(guessMs);
            var utcMs = guessMs - offset1;
            var offset2 = getOffsetMs(utcMs);
            if (offset2 !== offset1) {
                utcMs = guessMs - offset2;
            }
            return new Date(utcMs);
        } catch (e) {
            return null;
        }
    }

    var IBAN_LENGTHS = {
        AL: 28, AD: 24, AT: 20, AZ: 28, BH: 22,
        BY: 28, BE: 16, BA: 20, BR: 29, BG: 22,
        CR: 22, HR: 21, CY: 28, CZ: 24, DK: 18,
        DO: 28, EE: 20, FO: 18, FI: 18, FR: 27,
        GE: 22, DE: 22, GI: 23, GR: 27, GL: 18,
        GT: 28, HU: 28, IS: 26, IE: 22, IL: 23,
        IT: 27, JO: 30, KZ: 20, XK: 20, KW: 30,
        LV: 21, LB: 28, LI: 21, LT: 20, LU: 20,
        MK: 19, MT: 31, MR: 27, MU: 30, MD: 24,
        MC: 27, ME: 22, NL: 18, NO: 15, PK: 24,
        PS: 29, PL: 28, PT: 25, QA: 29, RO: 24,
        LC: 32, SM: 27, ST: 25, SA: 24, RS: 22,
        SC: 31, SK: 24, SI: 19, ES: 24, SE: 24,
        CH: 21, TL: 23, TN: 24, TR: 26, UA: 29,
        AE: 23, GB: 22, VA: 22, VG: 24,
        AO: 25, BF: 28, BI: 27, BJ: 28, CF: 27,
        CG: 27, CI: 28, CM: 27, CV: 25, DJ: 27,
        DZ: 26, EG: 29, FK: 18, GA: 27, GQ: 27,
        GW: 25, HN: 28, IQ: 23, IR: 26, KM: 27,
        LY: 25, MA: 28, MG: 27, ML: 28, MN: 20,
        MZ: 25, NE: 28, NI: 32, OM: 23, RU: 33,
        SD: 18, SN: 28, SO: 23, SV: 28, TD: 27,
        TG: 28
    };

    var SEPA_COUNTRIES = {
        AD: true, AL: true, AT: true, BE: true, BG: true, CH: true, CY: true, CZ: true, DE: true, DK: true,
        EE: true, ES: true, FI: true, FR: true, GB: true, GI: true, GR: true, HR: true, HU: true, IE: true,
        IS: true, IT: true, LI: true, LT: true, LU: true, LV: true, MC: true, MD: true, ME: true, MK: true,
        MT: true, NL: true, NO: true, PL: true, PT: true, RO: true, RS: true, SE: true, SI: true, SK: true,
        SM: true, VA: true
    };

    var EEA_COUNTRIES = {
        AT: true, BE: true, BG: true, CY: true, CZ: true, DE: true, DK: true, EE: true, ES: true, FI: true,
        FR: true, GR: true, HR: true, HU: true, IE: true, IS: true, IT: true, LI: true, LT: true, LU: true,
        LV: true, MT: true, NL: true, NO: true, PL: true, PT: true, RO: true, SE: true, SI: true, SK: true
    };

    function isValidIban(rawIban) {
        var iban = String(rawIban || '').replace(/\s+/g, '').toUpperCase();
        if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]+$/.test(iban)) return false;
        var country = iban.substring(0, 2);
        if (!IBAN_LENGTHS[country] || iban.length !== IBAN_LENGTHS[country]) return false;
        var rearranged = iban.substring(4) + iban.substring(0, 4);
        var numeric = '';
        for (var i = 0; i < rearranged.length; i++) {
            var ch = rearranged.charCodeAt(i);
            if (ch >= 65 && ch <= 90) {
                numeric += String(ch - 55);
            } else {
                numeric += rearranged.charAt(i);
            }
        }
        var remainder = 0;
        for (var j = 0; j < numeric.length; j += 7) {
            var chunk = String(remainder) + numeric.substring(j, j + 7);
            remainder = parseInt(chunk, 10) % 97;
        }
        return remainder === 1;
    }

    function isValidBic(rawBic) {
        var bic = String(rawBic || '').trim().toUpperCase();
        if (bic.length !== 8 && bic.length !== 11) return false;
        return /^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/.test(bic);
    }

    function isValidPixKey(rawKey) {
        var key = String(rawKey || '').trim();
        if (!key) return false;
        if (/^\d{11}$/.test(key)) return true;
        if (/^\d{14}$/.test(key)) return true;
        if (key.length <= 77 && isValidEmail(key)) return true;
        if (/^\+[1-9]\d{7,14}$/.test(key)) return true;
        if (/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/.test(key)) return true;
        return false;
    }

    function transliterateToAscii(text) {
        var str = String(text == null ? '' : text);
        if (typeof str.normalize === 'function') {
            str = str.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return str
            .replace(/ß/g, 'ss')
            .replace(/Æ/g, 'AE').replace(/æ/g, 'ae')
            .replace(/Ø/g, 'O').replace(/ø/g, 'o')
            .replace(/Ł/g, 'L').replace(/ł/g, 'l')
            .replace(/Ð/g, 'D').replace(/ð/g, 'd')
            .replace(/Þ/g, 'TH').replace(/þ/g, 'th')
            .replace(/Œ/g, 'OE').replace(/œ/g, 'oe');
    }

    function emvTlv(id, value) {
        var strVal = String(value == null ? '' : value);
        var byteLen = stringToUtf8Bytes(strVal).length;
        var idPart = String(id).length < 2 ? '0' + String(id) : String(id);
        var lenPart = byteLen < 10 ? '0' + String(byteLen) : String(byteLen);
        return idPart + lenPart + strVal;
    }

    function computeCrc16(data) {
        var bytes = stringToUtf8Bytes(String(data == null ? '' : data));
        var crc = 0xFFFF;
        for (var i = 0; i < bytes.length; i++) {
            crc ^= (bytes[i] << 8);
            for (var j = 0; j < 8; j++) {
                if (crc & 0x8000) {
                    crc = ((crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    crc = (crc << 1) & 0xFFFF;
                }
            }
        }
        return crc.toString(16).toUpperCase().padStart(4, '0');
    }

    function sliceCodePoints(str, maxLen) {
        return Array.from(String(str == null ? '' : str)).slice(0, maxLen).join('');
    }

    function buildStaticPayload(type, values, options) {
        var v = values || {};
        var opts = options || {};
        var normalizedType = (type === 'twofa') ? '2fa' : String(type || '');
        var val = function (key) {
            return v[key] == null ? '' : String(v[key]);
        };

        if (normalizedType === 'text') {
            var text = val('text');
            if (!text) {
                return { payload: 'Sample Text Preview', isComplete: false, reason: 'Enter text to generate an exact preview.' };
            }
            return { payload: text, isComplete: true, reason: '' };
        }

        if (normalizedType === 'email') {
            var email = val('email');
            var subject = val('subject');
            var message = val('message');
            var emailOk = Boolean(email) && isValidEmail(email);
            var isComplete = emailOk && Boolean(message);
            var previewEmail = email || 'user@example.com';
            var payload = 'MATMSG:TO:' + escapeEmailMatmsg(previewEmail) + ';SUB:' + escapeEmailMatmsg(subject) + ';BODY:' + escapeEmailMatmsg(message) + ';;';
            var reason = !email || !message ? 'Enter a valid email address and message.' : (!emailOk ? 'Enter a valid email address.' : '');
            return { payload: payload, isComplete: isComplete, reason: reason };
        }

        if (normalizedType === 'phone') {
            var cc = val('country_code');
            var num = val('phone_number');
            var isComplete = Boolean(num);
            return {
                payload: 'TEL:' + (cc || (isComplete ? '' : '+1')) + (num || '5550199'),
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a phone number.'
            };
        }

        if (normalizedType === 'sms') {
            var cc = val('country_code');
            var num = val('phone_number');
            var msg = val('message');
            var isComplete = Boolean(num) && Boolean(msg);
            return {
                payload: 'SMSTO:' + (cc || (num ? '' : '+1')) + (num || '5550199') + ':' + msg,
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a phone number and SMS message.'
            };
        }

        if (normalizedType === 'whatsapp') {
            var cc = val('country_code');
            var num = val('phone_number');
            var msg = val('message');
            var isComplete = Boolean(num);
            var targetNum = (cc || (num ? '' : '+1')) + (num || '5550199');
            return {
                payload: 'https://wa.me/' + phpRawUrlEncode(targetNum) + '?text=' + phpRawUrlEncode(msg),
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a WhatsApp phone number.'
            };
        }

        if (normalizedType === 'skype') {
            var skypeUser = val('skype_username');
            var isComplete = Boolean(skypeUser);
            return {
                payload: 'skype:' + (skypeUser || 'skype_user') + '?call',
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a Skype username.'
            };
        }

        if (normalizedType === 'location') {
            var rawLat = val('latitude').trim();
            var rawLon = val('longitude').trim();
            var latNum = rawLat !== '' ? Number(rawLat) : NaN;
            var lonNum = rawLon !== '' ? Number(rawLon) : NaN;
            var validLat = rawLat !== '' && !isNaN(latNum) && isFinite(latNum) && latNum >= -90 && latNum <= 90;
            var validLon = rawLon !== '' && !isNaN(lonNum) && isFinite(lonNum) && lonNum >= -180 && lonNum <= 180;
            var isComplete = validLat && validLon;
            return {
                payload: 'GEO:' + (validLat ? String(latNum) : '0') + ',' + (validLon ? String(lonNum) : '0') + ';',
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter valid latitude (-90 to 90) and longitude (-180 to 180).'
            };
        }

        if (normalizedType === 'vcard') {
            var fullName = val('full_name');
            var phone = val('phone');
            var isComplete = Boolean(fullName) && Boolean(phone);
            var website = cleanVcardProp(val('website'));
            var formattedUrl = website.substring(0, 4) !== 'http' ? 'http://' + website : website;
            var lines = [
                'BEGIN:VCARD',
                'VERSION:4.0',
                'N:' + cleanVcardProp(fullName || 'John Doe'),
                'NICKNAME:' + cleanVcardProp(val('nickname')),
                'EMAIL;TYPE=PREF,INTERNET:' + cleanVcardProp(val('email')),
                'URL:' + formattedUrl,
                'TEL:' + cleanVcardProp(phone || '+15550199'),
                'TEL;;TYPE=home:' + cleanVcardProp(val('home_phone')),
                'TEL;;TYPE=work:' + cleanVcardProp(val('work_phone')),
                'ORG:' + cleanVcardProp(val('company')),
                'ROLE:' + cleanVcardProp(val('role')),
                'CATEGORIES:' + cleanVcardProp(val('categories')),
                'NOTE:' + cleanVcardMultiline(val('note'))
            ];
            var photo = cleanVcardProp(val('photo'));
            if (photo) {
                var pathPart = photo.split(/[?#]/)[0];
                var dotIdx = pathPart.lastIndexOf('.');
                var ext = dotIdx !== -1 ? pathPart.substring(dotIdx + 1).toLowerCase() : '';
                if (ext === 'jpeg' || ext === 'jpg' || ext === 'png' || ext === 'gif' || ext === 'webp') {
                    var photoType = (ext === 'jpeg' || ext === 'jpg') ? 'JPEG' : ext.toUpperCase();
                    lines.push('PHOTO;VALUE=URL;TYPE=' + photoType + ':' + photo);
                }
            }
            lines.push(
                'ADR:;;' + cleanVcardProp(val('address')) + ';' +
                cleanVcardProp(val('city')) + ';' +
                cleanVcardProp(val('post_code')) + ';' +
                cleanVcardProp(val('state'))
            );
            lines.push('END:VCARD');
            return {
                payload: lines.join('\n'),
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter full name and phone number.'
            };
        }

        if (normalizedType === 'event') {
            var title = val('title');
            var start = val('start');
            var end = val('end');
            var tz = val('timezone') || 'Europe/Berlin';
            var startDate = start ? parseDateTimeInTimeZoneToUtc(start, tz) : null;
            var endDate = end ? parseDateTimeInTimeZoneToUtc(end, tz) : null;
            var isComplete = Boolean(title) && Boolean(startDate) && Boolean(endDate);
            var dtStartStr = startDate ? formatIcsUtcTimestamp(startDate) : '20260101T090000Z';
            var dtEndStr = endDate ? formatIcsUtcTimestamp(endDate) : '20260101T100000Z';
            var dtStampStr = opts.dtstamp || formatIcsUtcTimestamp(new Date());
            var uidStr = opts.uid || 'preview-event';
            var icsLines = [
                'BEGIN:VCALENDAR',
                'VERSION:2.0',
                'PRODID:-//hacksw/handcal//NONSGML v1.0//EN',
                'CALSCALE:GREGORIAN',
                'BEGIN:VEVENT',
                'LOCATION:' + escapeIcsString(val('location')),
                'DESCRIPTION:' + escapeIcsString(val('description')),
                'DTSTART:' + dtStartStr,
                'DTEND:' + dtEndStr,
                'SUMMARY:' + escapeIcsString(title || 'Sample Event'),
                'URL;VALUE=URI:' + escapeIcsString(val('url')),
                'DTSTAMP:' + dtStampStr,
                'UID:' + uidStr,
                'END:VEVENT',
                'END:VCALENDAR'
            ];
            return {
                payload: icsLines.join('\r\n'),
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter event title, start date, end date, and valid timezone.'
            };
        }

        if (normalizedType === 'bookmark') {
            var bUrl = val('url');
            var bTitle = val('title');
            var isComplete = Boolean(bUrl);
            return {
                payload: 'MEBKM:TITLE:' + bTitle + ';URL:' + (bUrl || 'https://example.com') + ';',
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a bookmark URL.'
            };
        }

        if (normalizedType === 'wifi') {
            var ssid = val('ssid');
            var pwd = val('password');
            var encUpper = val('encryption').trim().toUpperCase();
            var allowedEnc = { WPA: true, WEP: true, WPA2: true, NOPASS: true, '': true };
            if (!allowedEnc[encUpper]) encUpper = 'WPA';
            var emittedType = (encUpper === 'NOPASS' || encUpper === '') ? 'nopass' : encUpper;
            var isComplete = Boolean(ssid);
            return {
                payload: 'WIFI:T:' + emittedType + ';S:' + escapeWifi(ssid || 'MyNetwork') + ';P:' + escapeWifi(pwd) + ';;',
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a Wi-Fi network SSID.'
            };
        }

        if (normalizedType === 'paypal') {
            var payType = val('payment_type') || '_click';
            var payEmail = val('email');
            var itemName = val('item_name');
            var itemId = val('item_id');
            var rawAmt = val('amount');
            var currency = val('currency') || 'USD';
            var rawShip = val('shipping');
            var taxRate = val('tax_rate');

            var currencyUpper = currency.trim().toUpperCase();
            var maxDecimals = (currencyUpper === 'HUF' || currencyUpper === 'JPY' || currencyUpper === 'TWD') ? 0 : 2;
            var cleanAmount = rawAmt.trim().replace(/,/g, '.');
            var amtValid = Boolean(cleanAmount) && /^\d+(?:\.\d+)?$/.test(cleanAmount) && parseFloat(cleanAmount) >= 0;
            if (amtValid && cleanAmount.indexOf('.') !== -1) {
                var frac = cleanAmount.substring(cleanAmount.indexOf('.') + 1).replace(/0+$/, '');
                if (frac.length > maxDecimals) amtValid = false;
            }

            var cleanShipping = rawShip.trim() !== '' ? rawShip.trim().replace(/,/g, '.') : '';
            var shipValid = true;
            if (cleanShipping !== '') {
                shipValid = /^\d+(?:\.\d+)?$/.test(cleanShipping) && parseFloat(cleanShipping) >= 0;
                if (shipValid && cleanShipping.indexOf('.') !== -1) {
                    var sFrac = cleanShipping.substring(cleanShipping.indexOf('.') + 1).replace(/0+$/, '');
                    if (sFrac.length > maxDecimals) shipValid = false;
                }
            }

            var isComplete = Boolean(payEmail) && Boolean(itemName) && Boolean(rawAmt) && amtValid && shipValid;
            var payload = 'https://www.paypal.com/webapps/xorouter?' + phpHttpBuildQuery({
                cmd: payType,
                business: payEmail || 'merchant@example.com',
                item_name: itemName || 'Item',
                item_number: itemId,
                amount: amtValid ? cleanAmount : '0.00',
                currency_code: currency,
                shipping: cleanShipping !== '' ? cleanShipping : rawShip,
                tax_rate: taxRate
            });
            return {
                payload: payload,
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter PayPal email, item name, and valid amount.'
            };
        }

        if (normalizedType === 'bitcoin') {
            var btcAddr = val('address');
            var rawBtcAmt = val('amount');
            var btcLabel = val('label');
            var btcMsg = val('message');
            var cleanBtcAmt = rawBtcAmt.trim().replace(/,/g, '.');
            var btcAmtValid = Boolean(cleanBtcAmt) && /^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(cleanBtcAmt) && parseFloat(cleanBtcAmt) >= 0.00000001;
            if (btcAmtValid && cleanBtcAmt.indexOf('.') !== -1) {
                if (cleanBtcAmt.substring(cleanBtcAmt.indexOf('.') + 1).length > 8) btcAmtValid = false;
            }
            var isComplete = Boolean(btcAddr) && btcAmtValid;
            var btcParams = { amount: btcAmtValid ? cleanBtcAmt : '0.001' };
            if (btcLabel !== '') btcParams.label = btcLabel;
            if (btcMsg !== '') btcParams.message = btcMsg;
            return {
                payload: 'bitcoin:' + phpRawUrlEncode(btcAddr || '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa') + '?' + phpHttpBuildQuery(btcParams),
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a Bitcoin address and valid amount (min 0.00000001 BTC).'
            };
        }

        if (normalizedType === '2fa') {
            var algo = val('algorithms').trim().toLowerCase() || 'totp';
            var algoValid = (algo === 'totp' || algo === 'hotp');
            var cleanSecret = val('secret').trim().toUpperCase().replace(/[^A-Z2-7=]/g, '');
            var label = val('label');
            var issuer = val('issuer');
            var isComplete = algoValid && Boolean(cleanSecret) && Boolean(label);
            var encodedLabel = phpRawUrlEncode(label || 'Example:user@example.com');
            var encodedIssuer = phpRawUrlEncode(issuer);
            var otpPayload = 'otpauth://' + (algoValid ? algo : 'totp') + '/' + encodedLabel + '?secret=' + (cleanSecret || 'JBSWY3DPEHPK3PXP');
            if (encodedIssuer) {
                otpPayload += '&issuer=' + encodedIssuer;
            }
            return {
                payload: otpPayload,
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter algorithm, Base32 secret key, and account label.'
            };
        }

        if (normalizedType === 'telegram') {
            var tgUser = val('username').trim().replace(/^@+/, '');
            var tgMsg = val('message');
            var tgValid = Boolean(tgUser) && /^[A-Za-z0-9_]+$/.test(tgUser);
            var tgUrl = 'https://t.me/' + (tgUser || 'telegram_user');
            if (tgMsg) {
                tgUrl += '?text=' + phpUrlEncode(tgMsg.trim());
            }
            return {
                payload: tgUrl,
                isComplete: tgValid,
                reason: tgValid ? '' : 'Enter a valid Telegram username.'
            };
        }

        if (normalizedType === 'social') {
            var plat = val('platform').trim().toLowerCase() || 'instagram';
            var rawUser = val('username').trim();
            var customUrl = val('custom_url').trim();
            var socialUrl = '';
            var isComplete = false;
            var reason = 'Enter a social username or valid custom URL.';

            if (customUrl) {
                if (isValidHttpUrl(customUrl)) {
                    socialUrl = customUrl;
                    isComplete = true;
                    reason = '';
                } else {
                    socialUrl = customUrl;
                    reason = 'Custom URL must be a valid HTTP or HTTPS URL.';
                }
            } else if (rawUser) {
                var cleanUser = rawUser.replace(/^@+/, '');
                var patterns = {
                    youtube: /^[A-Za-z0-9_.\-]{3,30}$/,
                    instagram: /^[A-Za-z0-9_.]{1,30}$/,
                    linkedin: /^[A-Za-z0-9_\-]{3,100}$/,
                    twitter: /^[A-Za-z0-9_]{1,15}$/,
                    x: /^[A-Za-z0-9_]{1,15}$/,
                    tiktok: /^[A-Za-z0-9_.]{2,24}$/
                };
                var pat = patterns[plat] || /^[A-Za-z0-9_.\-]+$/;
                isComplete = pat.test(cleanUser);
                if (plat === 'youtube') socialUrl = 'https://youtube.com/@' + cleanUser;
                else if (plat === 'instagram') socialUrl = 'https://instagram.com/' + cleanUser;
                else if (plat === 'linkedin') socialUrl = 'https://linkedin.com/in/' + cleanUser;
                else if (plat === 'twitter' || plat === 'x') socialUrl = 'https://x.com/' + cleanUser;
                else if (plat === 'tiktok') socialUrl = 'https://tiktok.com/@' + cleanUser;
                else socialUrl = 'https://' + cleanUser;
                reason = isComplete ? '' : 'Enter a valid username for the selected platform.';
            } else {
                socialUrl = 'https://instagram.com/username';
            }

            return { payload: socialUrl, isComplete: isComplete, reason: reason };
        }

        if (normalizedType === 'crypto') {
            var cur = val('currency').trim().toLowerCase() || 'ethereum';
            var addr = val('address').trim();
            var cAmt = val('amount').trim();
            var cMsg = val('message').trim();
            var cAmtValid = true;
            var params = {};
            var cData = '';
            var displayAddr = addr || '0x71C7656EC7ab88b098defB751B7401B5f6d8976F';

            if (cur === 'ethereum' || cur === 'eth') {
                cData = 'ethereum:' + displayAddr;
                if (cAmt) {
                    var cleanEth = cAmt.replace(/,/g, '.');
                    if (!/^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(cleanEth) || parseFloat(cleanEth) <= 0) {
                        cAmtValid = false;
                    } else {
                        if (cleanEth.indexOf('.') !== -1) {
                            cleanEth = cleanEth.replace(/0+$/, '').replace(/\.$/, '');
                        }
                        params.value = cleanEth + 'e18';
                    }
                }
                if (cMsg) params.message = cMsg;
            } else if (cur === 'solana' || cur === 'sol') {
                cData = 'solana:' + displayAddr;
                if (cAmt) {
                    var cleanSol = cAmt.replace(/,/g, '.');
                    if (!/^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(cleanSol) || parseFloat(cleanSol) <= 0) {
                        cAmtValid = false;
                    } else {
                        params.amount = cleanSol;
                    }
                }
                if (cMsg) params.message = cMsg;
            } else if (cur === 'monero' || cur === 'xmr') {
                cData = 'monero:' + displayAddr;
                if (cAmt) {
                    var cleanXmr = cAmt.replace(/,/g, '.');
                    if (!/^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(cleanXmr) || parseFloat(cleanXmr) <= 0) {
                        cAmtValid = false;
                    } else {
                        params.tx_amount = cleanXmr;
                    }
                }
                if (cMsg) params.tx_description = cMsg;
            } else {
                cData = displayAddr;
            }

            var qs = phpHttpBuildQuery(params);
            if (qs) cData += '?' + qs;
            var isComplete = Boolean(addr) && cAmtValid;
            return {
                payload: cData,
                isComplete: isComplete,
                reason: !addr ? 'Enter a wallet address.' : (!cAmtValid ? 'Enter a valid positive amount.' : '')
            };
        }

        if (normalizedType === 'sepa') {
            var sepaName = val('name').trim();
            var sepaIban = val('iban').trim().replace(/\s+/g, '').toUpperCase();
            var sepaBic = val('bic').trim().toUpperCase();
            var sepaAmt = val('amount').trim();
            var sepaRem = val('remittance').trim();

            var valid = true;
            var reason = '';
            if (!sepaName || !sepaIban) {
                valid = false;
                reason = 'Enter beneficiary name and valid SEPA IBAN.';
            } else if (!isValidIban(sepaIban)) {
                valid = false;
                reason = 'Enter a valid IBAN.';
            } else {
                var country = sepaIban.substring(0, 2);
                if (!SEPA_COUNTRIES[country]) {
                    valid = false;
                    reason = 'IBAN must belong to a SEPA country.';
                } else if (sepaBic === '') {
                    if (!EEA_COUNTRIES[country]) {
                        valid = false;
                        reason = 'BIC is required for non-EEA SEPA countries.';
                    }
                } else if (!isValidBic(sepaBic)) {
                    valid = false;
                    reason = 'Enter a valid 8- or 11-character BIC/SWIFT code.';
                }
            }

            var formattedAmount = '';
            if (sepaAmt !== '') {
                var cleanSepaAmt = sepaAmt.replace(/,/g, '.');
                if (/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(cleanSepaAmt)) {
                    var sepaVal = parseFloat(cleanSepaAmt);
                    if (sepaVal >= 0.01 && sepaVal <= 999999999.99) {
                        formattedAmount = 'EUR' + sepaVal.toFixed(2);
                    } else {
                        valid = false;
                        reason = reason || 'Enter a valid EUR amount between 0.01 and 999999999.99.';
                    }
                } else {
                    valid = false;
                    reason = reason || 'Enter a valid EUR amount (up to 2 decimal places).';
                }
            }

            var sepaLines = [
                'BCD',
                '002',
                '1',
                'SCT',
                sepaBic,
                sliceCodePoints(sepaName || 'Beneficiary', 70),
                sepaIban || 'DE89370400440532013000',
                formattedAmount,
                '',
                '',
                sliceCodePoints(sepaRem, 140),
                ''
            ];
            return {
                payload: sepaLines.join('\n').replace(/[\r\n]+$/, ''),
                isComplete: valid,
                reason: reason
            };
        }

        if (normalizedType === 'pix') {
            var pixKey = val('pix_key').trim();
            var merchantName = val('merchant_name').trim();
            var merchantCity = val('merchant_city').trim();
            var pixAmt = val('amount').trim();
            var rawTxid = val('txid').trim() || '***';

            var valid = true;
            var reason = '';
            if (!pixKey || !merchantName || !merchantCity) {
                valid = false;
                reason = 'Enter Pix key, receiver name, and city.';
            } else if (!isValidPixKey(pixKey)) {
                valid = false;
                reason = 'Enter a valid Pix key (CPF, CNPJ, email, E.164 phone, or UUID).';
            }

            var effKey = pixKey || 'pix@example.com';
            var field26 = emvTlv('00', 'br.gov.bcb.pix') + emvTlv('01', effKey);
            var pixPayload = emvTlv('00', '01') +
                emvTlv('26', field26) +
                emvTlv('52', '0000') +
                emvTlv('53', '986');

            if (pixAmt !== '') {
                var cleanPixAmt = pixAmt.replace(/,/g, '.');
                if (/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(cleanPixAmt) && parseFloat(cleanPixAmt) > 0) {
                    pixPayload += emvTlv('54', parseFloat(cleanPixAmt).toFixed(2));
                } else {
                    valid = false;
                    reason = reason || 'Enter a valid positive BRL amount.';
                }
            }

            var cleanName = sliceCodePoints(transliterateToAscii(merchantName || 'RECEIVER').replace(/[^A-Za-z0-9 ]/g, ''), 25).trim() || 'NA';
            var cleanCity = sliceCodePoints(transliterateToAscii(merchantCity || 'SAO PAULO').replace(/[^A-Za-z0-9 ]/g, ''), 15).trim() || 'NA';
            pixPayload += emvTlv('58', 'BR') + emvTlv('59', cleanName) + emvTlv('60', cleanCity);

            var cleanTxid = '***';
            if (rawTxid !== '' && rawTxid !== '***') {
                var sanitizedTxid = sliceCodePoints(transliterateToAscii(rawTxid).replace(/[^A-Za-z0-9]/g, ''), 25);
                cleanTxid = sanitizedTxid !== '' ? sanitizedTxid : '***';
            }
            pixPayload += emvTlv('62', emvTlv('05', cleanTxid));
            var payloadWithoutCrc = pixPayload + '6304';
            return {
                payload: payloadWithoutCrc + computeCrc16(payloadWithoutCrc),
                isComplete: valid,
                reason: reason
            };
        }

        if (normalizedType === 'meeting') {
            var mPlat = val('platform').trim().toLowerCase() || 'zoom';
            var mId = val('meeting_id').trim();
            var mPwd = val('password').trim();
            var mUrl = val('url').trim();
            var targetUrl = '';
            var valid = false;
            var reason = 'Enter a meeting ID or direct invitation URL.';

            if (mUrl) {
                if (isValidHttpUrl(mUrl)) {
                    targetUrl = mUrl;
                    valid = true;
                    reason = '';
                } else {
                    targetUrl = mUrl;
                    reason = 'Invitation URL must be a valid HTTP or HTTPS URL.';
                }
            } else if (mPlat === 'teams') {
                targetUrl = 'https://teams.microsoft.com/';
                reason = 'Microsoft Teams requires a direct invitation URL.';
            } else if (mPlat === 'zoom' && mId) {
                var cleanZoomId = mId.replace(/[^0-9]/g, '');
                if (cleanZoomId) {
                    targetUrl = 'https://zoom.us/j/' + cleanZoomId + (mPwd ? '?pwd=' + phpUrlEncode(mPwd) : '');
                    valid = true;
                    reason = '';
                } else {
                    targetUrl = 'https://zoom.us/j/123456789';
                    reason = 'Enter a numeric Zoom meeting ID.';
                }
            } else if (mPlat === 'facetime' && mId) {
                var cleanFt = mId.replace(/[^0-9+\-@.a-zA-Z]/g, '');
                if (cleanFt) {
                    targetUrl = 'facetime:' + cleanFt;
                    valid = true;
                    reason = '';
                } else {
                    targetUrl = 'facetime:user@example.com';
                    reason = 'Enter a valid FaceTime ID.';
                }
            } else if (mId && mPlat !== 'teams') {
                if (isValidHttpUrl(mId)) {
                    targetUrl = mId;
                    valid = true;
                    reason = '';
                } else {
                    targetUrl = mId;
                    reason = 'Meeting ID must be a valid HTTP/HTTPS URL for this platform.';
                }
            } else {
                targetUrl = 'https://zoom.us/j/123456789';
            }

            return { payload: targetUrl, isComplete: valid, reason: reason };
        }

        if (normalizedType === 'mecard') {
            var mcName = val('name').trim();
            var isComplete = Boolean(mcName);
            var fields = ['N:' + escapeMecard(mcName || 'Doe, John', false)];
            var reading = val('reading');
            var tel = val('tel');
            var mcEmail = val('email');
            var memo = val('memo');
            var mcAddr = val('address');
            var mcUrl = val('url');
            if (reading) fields.push('SOUND:' + escapeMecard(reading.trim()));
            if (tel) fields.push('TEL:' + escapeMecard(tel.trim()));
            if (mcEmail) fields.push('EMAIL:' + escapeMecard(mcEmail.trim()));
            if (memo) fields.push('NOTE:' + escapeMecard(memo.trim()));
            if (mcAddr) fields.push('ADR:' + escapeMecard(mcAddr.trim()));
            if (mcUrl) fields.push('URL:' + escapeMecard(mcUrl.trim()));
            return {
                payload: 'MECARD:' + fields.join(';') + ';;',
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter a contact name.'
            };
        }

        if (normalizedType === 'medical') {
            var medName = val('name').trim();
            var isComplete = Boolean(medName);
            var medText = '--- EMERGENCY MEDICAL ID ---\n';
            medText += 'Name: ' + (medName || 'Emergency Contact') + '\n';
            var bloodType = val('blood_type');
            var allergies = val('allergies');
            var medications = val('medications');
            var emergencyContact = val('emergency_contact');
            var notes = val('notes');
            if (bloodType) medText += 'Blood Type: ' + bloodType.trim() + '\n';
            if (allergies) medText += 'Allergies: ' + allergies.trim() + '\n';
            if (medications) medText += 'Medications: ' + medications.trim() + '\n';
            if (emergencyContact) medText += 'Emergency Contact: ' + emergencyContact.trim() + '\n';
            if (notes) medText += 'Notes: ' + notes.trim() + '\n';
            return {
                payload: medText,
                isComplete: isComplete,
                reason: isComplete ? '' : 'Enter the patient name.'
            };
        }

        return { payload: 'https://example.com', isComplete: false, reason: 'Complete the required fields.' };
    }

    window.QrPreviewBuilders = {
        buildStaticPayload: buildStaticPayload,
        computeCrc16: computeCrc16,
        emvTlv: emvTlv,
        isValidIban: isValidIban,
        isValidBic: isValidBic,
        isValidPixKey: isValidPixKey
    };

    function extractFormData() {
        var $form = getActiveForm();
        var rawFg = $form.find('.input-foreground').val() || $form.find('input[name="foreground"]').val() || '#000000';
        var rawBg = $form.find('.input-background').val() || $form.find('input[name="background"]').val() || '#ffffff';
        var fg = toValidColor(rawFg, '#000000');
        var bg = toValidColor(rawBg, '#ffffff');

        var level = $form.find('.select-level').val() || $form.find('select[name="level"]').val() || 'M';
        var size = parseInt($form.find('.select-size').val() || $form.find('select[name="size"]').val() || 300, 10);
        var format = ($form.find('.select-format').val() || $form.find('select[name="format"]').val() || '').toUpperCase();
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

        var isDynamic = ($form.attr('id') === 'dynamic_form');
        var payload = 'https://example.com';
        var isPayloadReady = false;
        var payloadNotice = '';

        var $activePane = $('.tab-content .tab-pane.active');
        var activeTab = $activePane.attr('id') || '';
        var $payloadScope = $activePane.length ? $activePane : $form;

        var readField = function (selector) {
            var v = $payloadScope.find(selector).val();
            return (v === undefined || v === null) ? '' : String(v);
        };

        if (isDynamic) {
            payload = $form.find('input[name="link"]').val() || 'https://example.com/dynamic-preview';
            isPayloadReady = false;
            payloadNotice = 'This preview encodes your destination URL. The saved QR code will encode an auto-generated shortener slug; use Submit to generate the final file.';
        } else {
            var fieldValues = {};
            if (activeTab === 'text') {
                fieldValues.text = readField('textarea[name="text"]');
            } else if (activeTab === 'email') {
                fieldValues.email = readField('input[name="email"]');
                fieldValues.subject = readField('input[name="subject"]');
                fieldValues.message = readField('textarea[name="message"]');
            } else if (activeTab === 'phone') {
                fieldValues.country_code = readField('select[name="country_code"]');
                fieldValues.phone_number = readField('input[name="phone_number"]');
            } else if (activeTab === 'sms' || activeTab === 'whatsapp') {
                fieldValues.country_code = readField('select[name="country_code"]');
                fieldValues.phone_number = readField('input[name="phone_number"]');
                fieldValues.message = readField('textarea[name="message"]');
            } else if (activeTab === 'skype') {
                fieldValues.skype_username = readField('input[name="skype_username"]');
            } else if (activeTab === 'location') {
                fieldValues.latitude = readField('input[name="latitude"]');
                fieldValues.longitude = readField('input[name="longitude"]');
            } else if (activeTab === 'vcard') {
                fieldValues.full_name = readField('input[name="full_name"]');
                fieldValues.nickname = readField('input[name="nickname"]');
                fieldValues.email = readField('input[name="email"]');
                fieldValues.website = readField('input[name="website"]');
                fieldValues.phone = readField('input[name="phone"]');
                fieldValues.home_phone = readField('input[name="home_phone"]');
                fieldValues.work_phone = readField('input[name="work_phone"]');
                fieldValues.company = readField('input[name="company"]');
                fieldValues.role = readField('input[name="role"]');
                fieldValues.categories = readField('input[name="categories"]');
                fieldValues.note = readField('input[name="note"]');
                fieldValues.photo = readField('input[name="photo"]');
                fieldValues.address = readField('input[name="address"]');
                fieldValues.city = readField('input[name="city"]');
                fieldValues.post_code = readField('input[name="post_code"]');
                fieldValues.state = readField('input[name="state"]');
            } else if (activeTab === 'event') {
                fieldValues.title = readField('input[name="title"]');
                fieldValues.start = readField('input[name="start"]');
                fieldValues.end = readField('input[name="end"]');
                fieldValues.timezone = readField('select[name="timezone"]');
                fieldValues.location = readField('input[name="location"]');
                fieldValues.description = readField('input[name="description"]');
                fieldValues.url = readField('input[name="url"]');
            } else if (activeTab === 'bookmark') {
                fieldValues.url = readField('input[name="url"]');
                fieldValues.title = readField('input[name="title"]');
            } else if (activeTab === 'wifi') {
                fieldValues.encryption = readField('select[name="encryption"]');
                fieldValues.ssid = readField('input[name="ssid"]');
                fieldValues.password = readField('input[name="password"]');
            } else if (activeTab === 'paypal') {
                fieldValues.payment_type = readField('select[name="payment_type"]');
                fieldValues.email = readField('input[name="email"]');
                fieldValues.item_name = readField('input[name="item_name"]');
                fieldValues.item_id = readField('input[name="item_id"]');
                fieldValues.amount = readField('input[name="amount"]');
                fieldValues.currency = readField('select[name="currency"]');
                fieldValues.shipping = readField('input[name="shipping"]');
                fieldValues.tax_rate = readField('input[name="tax_rate"]');
            } else if (activeTab === 'bitcoin') {
                fieldValues.address = readField('input[name="address"]');
                fieldValues.amount = readField('input[name="amount"]');
                fieldValues.label = readField('input[name="label"]');
                fieldValues.message = readField('input[name="message"]');
            } else if (activeTab === 'twofa' || activeTab === '2fa') {
                fieldValues.algorithms = readField('select[name="algorithms"]');
                fieldValues.secret = readField('input[name="secret"]');
                fieldValues.label = readField('input[name="label"]');
                fieldValues.issuer = readField('input[name="issuer"]');
            } else if (activeTab === 'telegram') {
                fieldValues.username = readField('input[name="username"]');
                fieldValues.message = readField('textarea[name="message"]');
            } else if (activeTab === 'social') {
                fieldValues.platform = readField('select[name="platform"]');
                fieldValues.username = readField('input[name="username"]');
                fieldValues.custom_url = readField('input[name="custom_url"]');
            } else if (activeTab === 'crypto') {
                fieldValues.currency = readField('select[name="currency"]');
                fieldValues.address = readField('input[name="address"]');
                fieldValues.amount = readField('input[name="amount"]');
                fieldValues.message = readField('input[name="message"]');
            } else if (activeTab === 'sepa') {
                fieldValues.name = readField('input[name="name"]');
                fieldValues.iban = readField('input[name="iban"]');
                fieldValues.bic = readField('input[name="bic"]');
                fieldValues.amount = readField('input[name="amount"]');
                fieldValues.remittance = readField('input[name="remittance"]');
            } else if (activeTab === 'pix') {
                fieldValues.pix_key = readField('input[name="pix_key"]');
                fieldValues.merchant_name = readField('input[name="merchant_name"]');
                fieldValues.merchant_city = readField('input[name="merchant_city"]');
                fieldValues.amount = readField('input[name="amount"]');
                fieldValues.txid = readField('input[name="txid"]');
            } else if (activeTab === 'meeting') {
                fieldValues.platform = readField('select[name="platform"]');
                fieldValues.meeting_id = readField('input[name="meeting_id"]');
                fieldValues.password = readField('input[name="password"]');
                fieldValues.url = readField('input[name="url"]');
            } else if (activeTab === 'mecard') {
                fieldValues.name = readField('input[name="name"]');
                fieldValues.reading = readField('input[name="reading"]');
                fieldValues.tel = readField('input[name="tel"]');
                fieldValues.email = readField('input[name="email"]');
                fieldValues.memo = readField('input[name="memo"]');
                fieldValues.address = readField('input[name="address"]');
                fieldValues.url = readField('input[name="url"]');
            } else if (activeTab === 'medical') {
                fieldValues.name = readField('input[name="name"]');
                fieldValues.blood_type = readField('select[name="blood_type"]');
                fieldValues.allergies = readField('input[name="allergies"]');
                fieldValues.medications = readField('input[name="medications"]');
                fieldValues.emergency_contact = readField('input[name="emergency_contact"]');
                fieldValues.notes = readField('textarea[name="notes"]');
            }

            var built = buildStaticPayload(activeTab, fieldValues);
            payload = built.payload;
            isPayloadReady = built.isComplete;
            payloadNotice = built.reason;
        }

        return {
            foreground: fg,
            background: bg,
            level: level,
            size: size,
            format: format,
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
            isDynamic: isDynamic,
            isPayloadReady: isPayloadReady,
            payloadNotice: payloadNotice,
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

        // Compute effective ECC level BEFORE updating labels, canvas aria-label, and status text
        var eccName = { L: 'Low (7%)', M: 'Medium (15%)', Q: 'High (25%)', H: 'Best (30%)' };
        var eccMapping = {
            L: QRErrorCorrectLevel.L,
            M: QRErrorCorrectLevel.M,
            Q: QRErrorCorrectLevel.Q,
            H: QRErrorCorrectLevel.H
        };
        var hasEmblem = Boolean(customLogoDataUrl || presetLogoName);
        var effectiveLevel = hasEmblem ? 'H' : data.level;
        var eccAutoUpgraded = hasEmblem && data.level !== 'H';
        var eccLabel = eccAutoUpgraded
            ? 'Best (30%, auto-upgraded for emblem)'
            : (eccName[effectiveLevel] || effectiveLevel);
        var ecc = eccMapping[effectiveLevel] !== undefined ? eccMapping[effectiveLevel] : QRErrorCorrectLevel.M;

        // Update live info labels
        $('#preview-size-label').text(data.size + ' x ' + data.size + ' px' + (data.format ? ' (' + data.format + ')' : ''));
        $('#preview-ecc-label').text(eccLabel);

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

        if (data.isDynamic) {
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

        var $badge = $('#qr-preview-badge');
        var $notice = $('#qr-preview-notice');
        var $downloadHelp = $('#preview-download-help');

        if (matrixError) {
            // Oversized or unsupported payload: do not truncate data to avoid misleading QR preview
            var errorMessage = 'Payload exceeds preview size. Full QR generated on submit.';
            canvas.dataset.hasError = 'true';
            canvas.dataset.downloadAllowed = 'false';
            canvas.setAttribute('aria-label', 'Live QR code preview unavailable: ' + errorMessage);
            setPreviewError(errorMessage);
            scheduleStatusUpdate('');
            $badge.removeClass('badge-success badge-warning text-dark').addClass('badge-danger')
                .html('<i class="fas fa-times-circle mr-1" aria-hidden="true"></i> Preview Unavailable');
            $notice.hide();
            $downloadHelp.text('Preview download unavailable. Use Submit to generate the full-resolution QR code.');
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
        var canDownloadPreview = !data.isDynamic && data.isPayloadReady;
        canvas.dataset.downloadAllowed = canDownloadPreview ? 'true' : 'false';
        $('#btn-download-preview').prop('disabled', !canDownloadPreview);
        setPreviewError('');

        if (data.isDynamic) {
            $badge.removeClass('badge-success badge-danger').addClass('badge-warning text-dark')
                .html('<i class="fas fa-info-circle mr-1" aria-hidden="true"></i> Dynamic Target Preview');
            $notice.html('<i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i> <strong>Dynamic QR Preview:</strong> This preview encodes your destination URL. The saved QR code will encode an auto-generated shortener slug; use <strong>Submit</strong> to generate the final file.').show();
            $downloadHelp.html('Preview download is disabled for dynamic QR codes. Use <strong>Submit</strong> to save the final shortener QR code.');
        } else if (!data.isPayloadReady) {
            var escapedReason = $('<div>').text(data.payloadNotice || 'Fill in all required fields (*) with valid values to generate an exact static QR preview.').html();
            $badge.removeClass('badge-success badge-danger').addClass('badge-warning text-dark')
                .html('<i class="fas fa-exclamation-circle mr-1" aria-hidden="true"></i> Incomplete Static Preview');
            $notice.html('<i class="fas fa-info-circle mr-1" aria-hidden="true"></i> <strong>Incomplete Fields:</strong> ' + escapedReason).show();
            $downloadHelp.html('Complete all required fields to enable 240px preview PNG download, or use <strong>Submit</strong> for full-resolution exports.');
        } else {
            $badge.removeClass('badge-warning badge-danger text-dark').addClass('badge-success')
                .html('<i class="fas fa-check-circle mr-1" aria-hidden="true"></i> Exact Static Preview');
            $notice.hide();
            $downloadHelp.html('Quick 240px preview image. Use <strong>Submit</strong> to save full-resolution' + (data.format ? ' ' + data.format : '') + ' exports.');
        }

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
            if (
                $(this).prop('disabled') ||
                !canvas ||
                canvas.dataset.hasError === 'true' ||
                canvas.dataset.downloadAllowed !== 'true'
            ) {
                return;
            }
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
