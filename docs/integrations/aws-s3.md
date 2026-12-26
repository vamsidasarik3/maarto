# AWS S3 File & Image Storage Integration

## Purpose
Provide pluggable storage for Maarto images and private documents (invoices, technician/KYC documents) switching seamlessly between `local` and `s3` via `FILESYSTEM_DISK`, with MIME/size validation and temporary signed URLs for private files.

## Account Registration Requirements
- AWS account with an S3 bucket in `ap-south-1` (Mumbai) and an IAM user restricted strictly to that bucket (`s3:PutObject`, `s3:GetObject`, `s3:DeleteObject`, `s3:ListBucket`).
- Enable **Block Public Access** for private buckets/prefixes.

## Credentials Required
- `AWS_ACCESS_KEY_ID`
- `AWS_SECRET_ACCESS_KEY`
- `AWS_DEFAULT_REGION` (default `ap-south-1`)
- `AWS_BUCKET`

## Environment Variables
```env
FILESYSTEM_DISK=local
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=ap-south-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false
```

## Setup Instructions
1. Install AWS S3 Flysystem adapter when ready to enable S3:
   ```bash
   composer require league/flysystem-aws-s3-v3 "^3.0"
   ```
2. Add IAM credentials & bucket to `.env`.
3. Switch `FILESYSTEM_DISK=s3` when ready for new uploads (existing local files are NOT auto-migrated).
4. Run `php artisan config:clear && php artisan config:cache`.

## API Endpoints Used
- Private signed file download route (local fallback): `GET /files/private/{path}` (requires valid Laravel temporary signature).
- S3 private access: `Storage::disk('s3')->temporaryUrl($path, $expiration)`.

## Testing Procedure
- Automated tests use `Storage::fake('public')`, `Storage::fake('local')`, and `Storage::fake('s3')` to verify MIME/size validation, private visibility, signed URL generation, and deletion.

## Production Activation
1. Confirm `league/flysystem-aws-s3-v3` is installed in production `vendor/`.
2. Set `FILESYSTEM_DISK=s3` with bucket credentials and verify IAM policy is least-privilege.
3. Keep public images and private KYC/invoice documents separated by prefix and visibility.

## Known Limitations
- `league/flysystem-aws-s3-v3` is not yet installed in `composer.json` — install it before switching `FILESYSTEM_DISK=s3`.
- Existing local files remain on disk and continue to be served normally.
