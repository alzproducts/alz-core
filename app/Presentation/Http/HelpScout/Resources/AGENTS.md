# HelpScout API Resources

- Resources shape Domain objects to the HelpScout contract (${FRONTEND_APP} Zod schemas).
- Format dates as `DateTimeInterface::ATOM`.
- Omit null fields with `array_filter()`; never emit `null`.
