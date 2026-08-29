# NPShopOnline Protocol

NPShopOnline v1 is relay-only and transports selected LAN UDP datagrams inside a compact UDP envelope. It is deliberately not a VPN, TAP/TUN device, Ethernet bridge, or full IP stack.

Each relay datagram starts with `npshop::protocol::Header` from `npshop_protocol.hpp`.

Packet types:

- `Hello`: client joins a room with nickname, requested MTU, and capabilities.
- `HelloAck`: relay assigns `session_id` and `peer_id`.
- `KeepAlive`: maintains NAT state and liveness.
- `LanUdp`: selected LAN UDP payload plus original source/destination endpoint metadata.
- `Ping` / `Pong`: latency sampling.
- `Goodbye`: graceful leave.
- `Error`: relay-side rejection or protocol error.

Security model:

- The wire format reserves capability bits for libsodium `crypto_secretbox`.
- MVP backend can run in plaintext for local development, but production deployment should require `NPSHOP_RELAY_PSK` and compile with libsodium.
- Phase 2 should replace room PSKs with authenticated X25519 key exchange and relay-issued session keys.

LAN payload model:

- Only UDP datagrams matching configured ports/multicast/broadcast policy are encapsulated.
- The relay does not inspect game payloads beyond endpoint metadata.
- Unknown unicast destinations are fanned out within the room, mirroring the switch-lan-play fallback behavior.
