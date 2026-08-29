#pragma once

#include <array>
#include <cstddef>
#include <cstdint>
#include <cstring>
#include <string_view>

namespace npshop::protocol {

constexpr std::uint32_t Magic = 0x4e50534f; /* "NPSO" */
constexpr std::uint8_t VersionMajor = 1;
constexpr std::uint8_t VersionMinor = 0;
constexpr std::size_t MaxDatagramSize = 1400;
constexpr std::size_t MaxLanPayloadSize = 1200;
constexpr std::size_t RoomIdSize = 32;
constexpr std::size_t NicknameSize = 32;
constexpr std::size_t NonceSize = 24;
constexpr std::size_t TagSize = 16;
constexpr std::uint8_t FlagEncrypted = 1u << 0;
constexpr std::uint8_t FlagBroadcast = 1u << 1;

enum class PacketType : std::uint8_t {
    Hello = 1,
    HelloAck = 2,
    KeepAlive = 3,
    LanUdp = 4,
    Ping = 5,
    Pong = 6,
    Goodbye = 7,
    Error = 255,
};

enum class Capability : std::uint32_t {
    RelayOnly = 1u << 0,
    SecretBox = 1u << 1,
    LanUdp = 1u << 2,
};

#if defined(_MSC_VER)
#pragma pack(push, 1)
#define NPSO_PACKED
#else
#define NPSO_PACKED __attribute__((packed))
#endif

struct NPSO_PACKED Header {
    std::uint32_t magic;
    std::uint8_t version_major;
    std::uint8_t version_minor;
    std::uint8_t type;
    std::uint8_t flags;
    std::uint64_t session_id;
    std::uint64_t peer_id;
    std::uint64_t sequence;
    std::uint16_t payload_size;
    std::uint16_t reserved;
};

static_assert(sizeof(Header) == 36);

struct NPSO_PACKED HelloPayload {
    std::array<char, RoomIdSize> room_id{};
    std::array<char, NicknameSize> nickname{};
    std::uint32_t capabilities{};
    std::uint16_t mtu{};
    std::uint16_t reserved{};
};

struct NPSO_PACKED LanUdpPrefix {
    std::uint32_t src_ipv4;
    std::uint32_t dst_ipv4;
    std::uint16_t src_port;
    std::uint16_t dst_port;
    std::uint16_t payload_size;
    std::uint16_t reserved;
};

#if defined(_MSC_VER)
#pragma pack(pop)
#endif
#undef NPSO_PACKED

template <std::size_t Size>
inline void StoreFixed(std::array<char, Size> &out, std::string_view value) {
    const auto size = value.size() < out.size() - 1 ? value.size() : out.size() - 1;
    std::memcpy(out.data(), value.data(), size);
    out[size] = '\0';
}

inline bool ValidateHeader(const Header &header, std::size_t datagram_size) {
    if (datagram_size < sizeof(Header)) {
        return false;
    }
    if (header.magic != Magic || header.version_major != VersionMajor) {
        return false;
    }
    return sizeof(Header) + header.payload_size <= datagram_size;
}

inline Header MakeHeader(PacketType type, std::uint64_t session_id, std::uint64_t peer_id,
                         std::uint64_t sequence, std::uint16_t payload_size) {
    return Header{
        Magic,
        VersionMajor,
        VersionMinor,
        static_cast<std::uint8_t>(type),
        0,
        session_id,
        peer_id,
        sequence,
        payload_size,
        0,
    };
}

} // namespace npshop::protocol
