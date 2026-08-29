#!/usr/bin/env python3
import argparse
import socket
import struct
import time

MAGIC = 0x4E50534F
VERSION_MAJOR = 1
VERSION_MINOR = 0

TYPE_HELLO = 1
TYPE_HELLO_ACK = 2
TYPE_LAN_UDP = 4

HEADER = struct.Struct("<IBBBBQQQHH")
HELLO = struct.Struct("<32s32sIHH")
LAN_PREFIX = struct.Struct("<IIHHHH")


def header(packet_type, session_id=0, peer_id=0, sequence=1, payload=b""):
    return HEADER.pack(
        MAGIC,
        VERSION_MAJOR,
        VERSION_MINOR,
        packet_type,
        0,
        session_id,
        peer_id,
        sequence,
        len(payload),
        0,
    )


def fixed(text, size):
    data = text.encode("utf-8")[: size - 1]
    return data + b"\0" * (size - len(data))


def parse_header(data):
    if len(data) < HEADER.size:
        raise RuntimeError("short relay datagram")
    unpacked = HEADER.unpack_from(data)
    if unpacked[0] != MAGIC or unpacked[1] != VERSION_MAJOR:
        raise RuntimeError("bad relay header")
    return {
        "type": unpacked[3],
        "session_id": unpacked[5],
        "peer_id": unpacked[6],
        "sequence": unpacked[7],
        "payload_size": unpacked[8],
        "payload": data[HEADER.size : HEADER.size + unpacked[8]],
    }


def join(sock, relay, room, nickname):
    payload = HELLO.pack(fixed(room, 32), fixed(nickname, 32), 0x5, 1200, 0)
    sock.sendto(header(TYPE_HELLO, payload=payload) + payload, relay)
    data, _ = sock.recvfrom(1400)
    ack = parse_header(data)
    if ack["type"] != TYPE_HELLO_ACK:
        raise RuntimeError(f"expected HelloAck, got type {ack['type']}")
    return ack["session_id"], ack["peer_id"]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=28080)
    parser.add_argument("--room", default="smoke")
    args = parser.parse_args()

    relay = (args.host, args.port)
    a = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    b = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    a.settimeout(3)
    b.settimeout(3)

    a_session, a_peer = join(a, relay, args.room, "client-a")
    b_session, _ = join(b, relay, args.room, "client-b")

    payload = b"npso-smoke"
    prefix = LAN_PREFIX.pack(0, 0xFFFFFFFF, 5000, 5000, len(payload), 0)
    lan_payload = prefix + payload
    a.sendto(header(TYPE_LAN_UDP, a_session, a_peer, int(time.time()), lan_payload) + lan_payload, relay)

    data, _ = b.recvfrom(1400)
    packet = parse_header(data)
    if packet["type"] != TYPE_LAN_UDP:
        raise RuntimeError(f"expected LanUdp, got type {packet['type']}")
    if packet["session_id"] != a_session:
        raise RuntimeError("relay changed sender session id")
    received_prefix = LAN_PREFIX.unpack_from(packet["payload"])
    received_payload = packet["payload"][LAN_PREFIX.size:]
    if received_prefix[4] != len(payload) or received_payload != payload:
        raise RuntimeError("relayed payload mismatch")

    print(f"ok: session_a={a_session} session_b={b_session} payload={received_payload.decode()}")


if __name__ == "__main__":
    main()
