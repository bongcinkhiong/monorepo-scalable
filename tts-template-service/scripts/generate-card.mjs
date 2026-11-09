import Jimp from "jimp";
import fs from "fs";
import path from "path";
import { fileURLToPath } from "url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));

function sanitizeAndWrap(text, maxCharsPerWord = 32, maxLines = 5, maxTotal = 150) {
  if (!text) return "";
  let clean = text.trim();

  if (clean.length > maxTotal) {
    clean = clean.substring(0, maxTotal - 3) + "...";
  }

  let lines = clean.split(/\r?\n/);
  if (lines.length > maxLines) {
    lines = lines.slice(0, maxLines);
    lines[maxLines - 1] += "...";
  }

  const processedLines = lines.map((line) => {
    const words = line.split(" ");
    const newWords = [];
    for (const w of words) {
      if (w.length <= maxCharsPerWord) {
        newWords.push(w);
      } else {
        for (let i = 0; i < w.length; i += maxCharsPerWord) {
          newWords.push(w.substring(i, i + maxCharsPerWord));
        }
      }
    }
    return newWords.join(" ");
  });

  return processedLines.join("\n");
}

async function generateCard(options) {
  const rawJudul = (options.judul || "Judul Puisi").trim();
  const rawPenulis = (options.penulis || "").trim();
  const rawBait = (options.bait || options.kutipan || options.text || "Isi penggalan bait puisi...").trim();
  const bg = options.bg || "latar1";

  const judul = sanitizeAndWrap(rawJudul, 25, 2, 50);
  const penulis = sanitizeAndWrap(rawPenulis, 25, 1, 35);
  const barisPenulis = penulis ? `by ${penulis}` : "";
  const bait = sanitizeAndWrap(rawBait, 32, 5, 150);

  const W = 640;
  const H = 360;

  let image;
  // Check if local background exists
  const bgPath = path.resolve(__dirname, `../resources/backgrounds/${bg}.jpeg`);
  if (fs.existsSync(bgPath)) {
    image = await Jimp.read(bgPath);
    image.resize(W, H);
  } else {
    // Elegant dark parchment / navy fallback background
    image = new Jimp(W, H, 0x1e293bff); // slate-800
  }

  const judulPanjang = rawJudul.length > 25;
  const fontJudul = await Jimp.loadFont(
    judulPanjang ? Jimp.FONT_SANS_16_BLACK : Jimp.FONT_SANS_32_BLACK
  );
  const fontPenulis = await Jimp.loadFont(Jimp.FONT_SANS_16_BLACK);
  const fontBait = await Jimp.loadFont(Jimp.FONT_SANS_16_BLACK);

  const tinggiJudul = judulPanjang ? 20 : 38;
  const gapPenulis = barisPenulis ? 12 : 0;
  const tinggiPenulis = barisPenulis ? 20 : 0;
  const gapBait = 30;
  const tinggiBait = bait.split("\n").length * 20;

  const totalTinggiBlok = tinggiJudul + gapPenulis + tinggiPenulis + gapBait + tinggiBait;
  const startY = Math.max(40, Math.round((H - totalTinggiBlok) * 0.44));

  const printJudul = (offsetX) =>
    image.print(
      fontJudul,
      offsetX,
      startY,
      { text: judul, alignmentX: Jimp.HORIZONTAL_ALIGN_CENTER },
      W
    );
  printJudul(-1);
  printJudul(1);
  printJudul(0);

  let currentY = startY + tinggiJudul + gapPenulis;
  if (barisPenulis) {
    image.print(
      fontPenulis,
      0,
      currentY,
      { text: barisPenulis, alignmentX: Jimp.HORIZONTAL_ALIGN_CENTER },
      W
    );
    currentY += tinggiPenulis;
  }

  currentY += gapBait;
  const qW = W - 60;
  const qH = Math.max(120, tinggiBait + 40);
  const baitBuf = new Jimp(qW, qH, 0x00000000);

  baitBuf.print(
    fontBait,
    0,
    0,
    { text: bait, alignmentX: Jimp.HORIZONTAL_ALIGN_CENTER },
    qW
  );

  const shearFactor = 0.17;
  const baitMiring = new Jimp(qW, qH, 0x00000000);

  baitBuf.scan(0, 0, qW, qH, function (x, y, idx) {
    const a = this.bitmap.data[idx + 3];
    if (a > 0) {
      const shiftX = Math.round((qH - y) * shearFactor) - Math.round((qH * shearFactor) / 2);
      const targetX = x + shiftX;
      if (targetX >= 0 && targetX < qW) {
        const targetIdx = (qW * y + targetX) << 2;
        baitMiring.bitmap.data[targetIdx] = this.bitmap.data[idx];
        baitMiring.bitmap.data[targetIdx + 1] = this.bitmap.data[idx + 1];
        baitMiring.bitmap.data[targetIdx + 2] = this.bitmap.data[idx + 2];
        baitMiring.bitmap.data[targetIdx + 3] = a;
      }
    }
  });

  image.composite(baitMiring, 30, currentY);

  return await image.getBufferAsync(Jimp.MIME_JPEG);
}

// CLI handler for Laravel Process execution
const args = process.argv.slice(2);
const options = {};
for (let i = 0; i < args.length; i += 2) {
  const key = args[i].replace(/^--/, "");
  options[key] = args[i + 1];
}

generateCard(options)
  .then((buffer) => {
    process.stdout.write(buffer);
  })
  .catch((err) => {
    console.error(err);
    process.exit(1);
  });

