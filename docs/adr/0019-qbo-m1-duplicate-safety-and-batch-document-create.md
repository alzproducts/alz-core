# M1 duplicate safety is the lease, the post-once record and a DocNumber lookup before every post; documents are created by SDK batch calls

In M1, duplicate safety is the sync row's lease and post-once record (`OrderSyncRepositoryInterface`) and a DocNumber lookup before every post (COR-338). Every Invoice and SalesReceipt create is a QuickBooks PHP SDK batch call per chunk; customer find is one query per chunk, kept out of the document batch. No stable or idempotent `requestid` is sent: the SDK's `Batch::Execute()` sends a random id on every call, which gives no duplicate protection across retries, and M1 does not hand-build a batch request (COR-294).

The SDK v6.4.1 source and Intuit's documentation say per-item Faults in a batch response are parsed without throwing, keeping only the first error code; a batch holds at most 30 items; and each company allows 40 batch requests per minute. Any of these results overturns this decision:

- one bad item fails its whole chunk instead of only its own item;
- QBO caps a batch below the chunk size;
- the 40-per-minute batch limit throttles a range run;
- QBO rejects `IN` on `DisplayName` (the fallback is one find per distinct name).

## Considered Options

- One customer find per order, as in the Zap: rejected because it costs one call per distinct customer instead of one per chunk, against the 500-per-minute limit and the manual sync's server deadline, for the same match.
- Putting the customer query or customer creates inside the document batch: rejected because batch items are independent and unordered, so an invoice cannot use a customer found or created in the same batch, and Intuit advises against batching list entities.
- Hand-building a batch request without a `requestid`: rejected because it is new code beyond Zap parity and still gives no idempotency.
- QBO's own duplicate-DocNumber check (Fault 6140), or separate `adopted` and `needs_review` outcomes for a match: deferred as COR-321 points 2 and 3, undecided. A match, voided documents included, records the row `synced`.

## Consequences

- A post can reach QBO and go unrecorded: a whole-batch timeout, or a worker dying between the call and the record, leaves a posted document with no post-once record, and its row holds `outcome_unknown` or stays `processing` until its lease expires. A later run's DocNumber lookup records a document it finds as `synced`, but can still post a second one if QBO does not show the first yet (its settle window is about 120 s), or if the first was renumbered or deleted. COR-347 reviews the remaining cases.
- Overlapping runs can both miss and create the same customer, as the Zap can; serialising customer find-or-create per company is COR-321 point 14, undecided.
