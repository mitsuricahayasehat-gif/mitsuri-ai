# n8n Workflow — Mitsuri AI Image Generation

File [mitsuri-ai-image-generation-v1.json](./workflows/mitsuri-ai-image-generation-v1.json) adalah template workflow terpisah untuk menghasilkan gambar menggunakan **Google Gemini Image API**, tanpa mengubah workflow generasi teks (`Mitsuri AI - Generate Content v3`).

## Langkah Import & Aktivasi di n8n

1. Buka n8n di jaringan lokal (`http://172.16.11.202:5678`).
2. Klik menu **Create Workflow** (atau ikon **⋯ → Import from File**).
3. Pilih file `n8n/workflows/mitsuri-ai-image-generation-v1.json`.
4. Klik node **Google Gemini Image API** → pada bagian **Credential for Google Gemini (PaLM) API**, pilih credential Google Gemini yang sudah ada di n8n.
   - *(Catatan: jika credential Gemini lama Anda menggunakan tipe **Header Auth** dengan header `x-goog-api-key` seperti di workflow `Generate Content v3`, ubah Authentication node menjadi **Generic Credential Type → Header Auth** dan pilih credential lama tersebut.)*
5. Klik **Save**, lalu aktifkan toggle **Published / Active**.
6. Endpoint produksi yang aktif di jaringan internal Docker:
   `http://n8n:5678/webhook/mitsuri-ai/generate-image-v1`

## Kontrak Request dari Laravel

```json
{
  "request_id": "550e8400-e29b-41d4-a716-446655440000",
  "provider": "google",
  "model": "gemini-2.5-flash-image",
  "aspect_ratio": "4:5",
  "prompt": "..."
}
```

## Ekstensi Multi-Provider (Tahap Selanjutnya: ChatGPT / OpenAI)

Ketika nanti Anda ingin menambahkan **ChatGPT / OpenAI Image Generation**, cukup buat workflow terpisah `mitsuri-ai-image-generation-openai-v1.json` (atau cabang provider di Laravel via `ImageGeneratorInterface`) tanpa mengubah struktur penyimpanan gambar maupun UI Filament.
