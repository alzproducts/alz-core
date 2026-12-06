# Google Ads Infrastructure

- The transport runs over REST because `ext-grpc` is not installed and `google/gax` falls back automatically. Installing `ext-grpc` enables gRPC with no code change.
