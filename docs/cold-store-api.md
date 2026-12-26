# Cold store API

Send a JSON `POST` request to `/api/cold-store-temperatures` with the existing
`X-API-Key` header. Continue sending one reading for every configured temperature
sensor. The `machine_status` object is optional for compatibility with the
temperature-only sender. When provided, it must include every equipment group
and all five signals. Send `true` or `1` for ON, `false` or `0` for OFF, and
`null` when a signal cannot be read. Never substitute OFF for an unknown value.

Example request body:

```json
{
  "recorded_at": "2026-12-26T10:00:00+06:30",
  "readings": [
    {"cold_store": "cs_1_chill_pv", "temperature": 2.5},
    {"cold_store": "cs_1_cold_pv", "temperature": -18.2},
    {"cold_store": "cs_2_pv", "temperature": -18.1},
    {"cold_store": "cs_3_pv", "temperature": -17.9},
    {"cold_store": "cs_4_pv", "temperature": -18.3},
    {"cold_store": "cs_5_pv", "temperature": -18.0}
  ],
  "machine_status": {
    "cs_1_chill_a": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false},
    "cs_1_chill_b": {"compressor": false, "condenser": false, "evaporator": false, "defrost": false, "alarm": false},
    "cs_1_cold_a": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false},
    "cs_1_cold_b": {"compressor": false, "condenser": false, "evaporator": false, "defrost": false, "alarm": false},
    "cs_2": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false},
    "cs_3": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false},
    "cs_4": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false},
    "cs_5": {"compressor": true, "condenser": true, "evaporator": true, "defrost": false, "alarm": false}
  }
}
```

`recorded_at` is optional; Laravel uses the current time when it is absent. A
timestamp with an offset is converted to the application's timezone before
storage. Naive timestamps are interpreted in the application's timezone.
Requests older than the latest saved reading are rejected with HTTP 422 so they
cannot overwrite the current status. Invalid or incomplete status objects are
also rejected with HTTP 422, without saving any part of the request.

Every accepted request updates the latest readings. A history row is saved for
each sensor and supplied equipment group when at least five minutes have passed
since its previous history row. This is based on the reading time; it does not
force saves onto exact clock boundaries. The response's
`temperature_history_count` and `equipment_history_count` report how many
history rows were saved by that request.
