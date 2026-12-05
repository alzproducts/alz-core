# Infrastructure Jobs

- Jobs rarely log. The UseCase logs the input context, and `Queue::before`, `Queue::after` and `Queue::failing` log start, completion and failure centrally.
