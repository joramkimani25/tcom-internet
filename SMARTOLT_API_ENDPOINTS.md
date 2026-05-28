# SmartOLT API - Complete Endpoint Reference

**Base URL:** `https://{{subdomain}}.smartolt.com`  
**Auth Header:** `X-Token: {{api_key}}`  
**Total Endpoints:** 107

---

## System / OLT Management

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 1 | GET | `/api/system/get_olts` | Gets list of all OLTs (names, IPs, telnet/SNMP ports, unique IDs) | — |
| 2 | GET | `/api/olt/get_olts_uptime_and_env_temperature` | Gets all OLTs uptimes and environment temperatures | — |
| 3 | GET | `/api/system/get_olt_cards_details/{{olt_id}}` | Gets OLT cards by OLT ID (slot, type, ports, software version, status, role) | `olt_id` (path) |
| 4 | GET | `/api/system/get_olt_pon_ports_details/{{olt_id}}` | Gets OLT PON ports by OLT ID (slot, port, type, admin state, status, ONUs count, signal, TX power) | `olt_id` (path) |
| 5 | GET | `/api/system/get_outage_pons/{{olt_id}}` | Gets OLT PON ports with outage details and last status change | `olt_id` (path) |
| 6 | GET | `/api/system/get_olt_uplink_ports_details/{{olt_id}}` | Gets OLT uplink ports (name, description, type, speed, status, traffic) | `olt_id` (path) |
| 38 | POST | `/api/system/save_config` | Save OLTs config | — |

## ONU Types

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 7 | GET | `/api/system/get_onu_types` | Gets all ONU types (ID, name, PON type, ports, CATV, custom profiles, capability) | — |
| 8 | GET | `/api/system/get_onu_types_by_pon_type/{{pon_type}}` | Gets ONU types by PON type ("gpon" or "epon") | `pon_type` (path) |
| 9 | GET | `/api/system/get_onu_type_image/{{onu_type_unique_id}}` | Gets ONU type PNG image | `onu_type_unique_id` (path) |
| 10 | POST | `/api/system/add_onu_type` | Adds a new ONU type | `name`, `pon_type`, `ethernet_ports_nr`, `wifi_ssids_nr`, `voip_ports_nr`, `catv`, `allow_custom_profiles`, `capability` |

## Zones & ODBs

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 11 | GET | `/api/system/get_zones` | Gets all zones (ID, name) | — |
| 12 | POST | `/api/system/add_zone` | Adds a new zone | `zone` |
| 13 | GET | `/api/system/get_odbs/{{zone_id}}` | Gets all ODBs (optionally filtered by zone ID) | `zone_id` (path, optional) |
| 14 | POST | `/api/system/add_odb` | Adds a new ODB | `zone`, `name`, `nr_of_ports`, `latitude`, `longitude` |

## Speed Profiles & VLANs

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 15 | GET | `/api/system/get_speed_profiles` | Gets all speed profiles (ID, name, speed, direction) | — |
| 16 | GET | `/api/olt/get_vlans/{{olt_id}}` | Gets OLT VLANs by OLT ID | `olt_id` (path) |
| 17 | POST | `/api/olt/add_vlan/{{olt_id}}` | Adds a VLAN to specified OLT | `vlan`, `description`, `for_iptv`, `for_mgmt_voip`, `dhcp_snooping`, `lan_to_lan` |

## Billing

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 18 | GET | `/api/system/get_billing_details` | Gets all OLTs subscription details (status, end date) | — |

## Unconfigured ONUs

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 19 | GET | `/api/onu/unconfigured_onus` | Gets all unconfigured ONUs on all OLTs | — |
| 20 | GET | `/api/onu/unconfigured_onus_for_olt/{{olt_id}}` | Gets unconfigured ONUs for a specific OLT | `olt_id` (path) |

## ONU Bulk Status/Details (with query filters)

All support optional query params: `olt_id`, `board`, `port`, `zone`

| # | Method | URL Path | Description | Extra Query Params |
|---|--------|----------|-------------|--------------------|
| 21 | GET | `/api/onu/get_onus_statuses` | Gets all ONUs statuses | `?olt_id=&board=&port=&zone=` |
| 22 | GET | `/api/onu/get_onus_administrative_statuses` | Gets all ONUs administrative statuses | `?olt_id=&board=&port=&zone=` |
| 23 | GET | `/api/onu/get_onus_catv_statuses` | Gets all ONUs CATV statuses | `?olt_id=&board=&port=&zone=` |
| 24 | GET | `/api/onu/get_onus_signals` | Gets all ONUs signals | `?olt_id=&board=&port=&zone=` |
| 25 | GET | `/api/onu/get_all_onus_details` | Gets all ONUs details | `?olt_id=&board=&port=&zone=&odb=` |
| 26 | GET | `/api/onu/get_all_onus_gps_coordinates` | Gets all ONUs GPS coordinates | `?olt_id=&board=&port=&zone=` |

## ONU Individual Queries (by external ID or SN)

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 27 | GET | `/api/onu/get_onu_status/{{onu_external_id}}` | Gets ONU status (Online/Power fail/LOS/Offline) | `onu_external_id` (path) |
| 28 | GET | `/api/onu/get_onu_administrative_status/{{onu_external_id}}` | Gets ONU admin status (Enabled/Disabled) | `onu_external_id` (path) |
| 29 | GET | `/api/onu/get_onu_catv_status/{{onu_external_id}}` | Gets ONU CATV status | `onu_external_id` (path) |
| 30 | GET | `/api/onu/get_onu_signal/{{onu_external_id}}` | Gets ONU signal (Critical/Warning/Very good + dBm value) | `onu_external_id` (path) |
| 31 | GET | `/api/onu/get_onu_details/{{onu_external_id}}` | Gets full ONU details (name, SN, board, port, etc.) | `onu_external_id` (path) |
| 32 | GET | `/api/onu/get_onus_details_by_sn/{{onu_sn}}` | Gets ONU details by serial number | `onu_sn` (path) |
| 33 | GET | `/api/onu/get_onu_full_status_info/{{onu_external_id}}` | Gets ONU full status info (for troubleshooting individual ONUs) | `onu_external_id` (path) |
| 34 | GET | `/api/onu/get_running_config/{{onu_external_id}}` | Gets ONU running config from OLT | `onu_external_id` (path) |
| 35 | GET | `/api/onu/get_onu_signal_graph/{{onu_external_id}}/{{graph_type}}` | Gets ONU signal graph (hourly/daily/weekly/monthly/yearly) | `onu_external_id`, `graph_type` (path) |
| 36 | GET | `/api/onu/get_onu_traffic_graph/{{onu_external_id}}/{{graph_type}}` | Gets ONU traffic graph (hourly/daily/weekly/monthly/yearly) | `onu_external_id`, `graph_type` (path) |
| 37 | GET | `/api/onu/get_onu_speed_profiles/{{onu_external_id}}` | Gets ONU upload/download speed profiles | `onu_external_id` (path) |

## ONU Authorization & Core Actions

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 39 | POST | `/api/onu/authorize_onu` | Authorize an ONU on an OLT | `olt_id`, `pon_type`, `gpon_channel`, `epon_channel`, `board`, `port`, `sn`, `onu_type`, `custom_profile`, `onu_mode`, `cvlan`, `svlan`, `tag_transform_mode`, `use_other_all_tls_vlan`, `vlan`, `zone`, `odb`, `name`, `address_or_comment`, `onu_external_id`, `upload_speed_profile_name`, `download_speed_profile_name` |
| 40 | POST | `/api/onu/move/{{onu_external_id}}` | Move ONU to different board/port | `olt_id`, `board`, `port` |
| 100 | POST | `/api/onu/reboot/{{onu_external_id}}` | Reboot ONU | — |
| 101 | POST | `/api/onu/resync_config/{{onu_external_id}}` | Resync ONU config | — |
| 102 | POST | `/api/onu/restore_factory_defaults/{{onu_external_id}}` | Restore ONU factory defaults | — |
| 103 | POST | `/api/onu/disable/{{onu_external_id}}` | Disable ONU | — |
| 104 | POST | `/api/onu/bulk_disable` | Disable multiple ONUs | `onus_external_ids` |
| 105 | POST | `/api/onu/enable/{{onu_external_id}}` | Enable ONU | — |
| 106 | POST | `/api/onu/bulk_enable` | Enable multiple ONUs | `onus_external_ids` |
| 107 | POST | `/api/onu/delete/{{onu_external_id}}` | Delete ONU | — |

## ONU Configuration Updates

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 41 | POST | `/api/onu/update_pon_channel/{{onu_external_id}}` | Update ONU PON channel | `pon_channel` |
| 42 | POST | `/api/onu/update_sn/{{onu_external_id}}` | Update ONU SN/MAC | `new_sn` |
| 43 | POST | `/api/onu/change_onu_type/{{onu_external_id}}` | Update ONU type | `onu_type` |
| 44 | POST | `/api/onu/change_custom_profile/{{onu_external_id}}` | Update ONU custom profile | `custom_profile` |
| 45 | POST | `/api/onu/update_location_details/{{onu_external_id}}` | Update ONU location details | `zone`, `odb`, `odb_port`, `name`, `address_or_comment`, `contact`, `latitude`, `longitude` |
| 46 | POST | `/api/onu/update_unique_external_id/{{onu_external_id}}` | Update ONU unique external ID | `onu_external_id` |
| 47 | POST | `/api/onu/update_unique_external_id_by_board_port_onu` | Update ONU external ID by board/port/ONU number | `olt_id`, `board`, `port`, `onu_number`, `onu_external_id` |
| 48 | POST | `/api/onu/update_unique_external_id_by_sn` | Update ONU external ID by SN | `olt_id`, `sn`, `onu_external_id` |
| 49 | POST | `/api/onu/update_attached_vlans/{{onu_external_id}}` | Update ONU attached VLANs | `add_vlans`, `remove_vlans` |
| 50 | POST | `/api/onu/update_main_vlan/{{onu_external_id}}` | Update ONU main VLAN-ID | `vlan` |
| 51 | POST | `/api/onu/update_onu_mode/{{onu_external_id}}` | Update ONU mode | `onu_mode` |
| 67 | POST | `/api/onu/update_max_mac_learn/{{onu_external_id}}` | Update ONU max-mac-learn | `enable_max_mac_learn`, `max_mac_learn` |
| 76 | POST | `/api/onu/update_onu_speed_profiles/{{onu_external_id}}` | Update ONU speed profiles | `upload_speed_profile_name`, `download_speed_profile_name` |
| 77 | POST | `/api/onu/bulk_update_speed_profiles` | Update multiple ONUs speed profiles | `onus_external_ids`, `upload_speed_profile_name`, `download_speed_profile_name` |
| 78 | POST | `/api/onu/update_service_port/{{onu_external_id}}` | Update ONU service port | `service_port`, `cvlan`, `svlan`, `tag_transform_mode`, `use_other_all_tls_vlan`, `vlan`, `upload_speed_profile_name`, `download_speed_profile_name` |

## ONU Management IP

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 52 | POST | `/api/onu/set_onu_mgmt_ip_inactive/{{onu_external_id}}` | Set ONU Mgmt IP to Inactive | — |
| 53 | POST | `/api/onu/set_onu_mgmt_ip_static_ip/{{onu_external_id}}` | Set ONU Mgmt IP to Static IP | `vlan`, `cvlan`, `svlan`, `tag_transform_mode`, `ipv4_address`, `subnet_mask`, `gateway`, `dns1`, `dns2` |
| 54 | POST | `/api/onu/set_onu_mgmt_ip_dhcp/{{onu_external_id}}` | Set ONU Mgmt IP to DHCP | `vlan`, `cvlan`, `svlan`, `tag_transform_mode` |

## ONU TR069

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 55 | POST | `/api/onu/enable_tr069/{{onu_external_id}}` | Enable ONU TR069 | `tr069_profile` |
| 56 | POST | `/api/onu/disable_tr069/{{onu_external_id}}` | Disable ONU TR069 | — |

## ONU VoIP

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 57 | POST | `/api/onu/set_onu_voip_disabled/{{onu_external_id}}` | Set ONU VoIP to Disabled | — |
| 58 | POST | `/api/onu/set_onu_voip_enabled/{{onu_external_id}}` | Set ONU VoIP to Enabled | `voip_attach_to` |
| 59 | POST | `/api/onu/enable_onu_voip_port/{{onu_external_id}}` | Enable ONU VoIP port | `voip_port`, `voip_profile_name`, `phone_number`, `sip_userid`, `password` |
| 60 | POST | `/api/onu/disable_onu_voip_port/{{onu_external_id}}` | Disable ONU VoIP port | `voip_port` |

## ONU WAN Configuration

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 61 | POST | `/api/onu/set_onu_wan_mode_setup_via_onu_webpage/{{onu_external_id}}` | Set ONU WAN mode to Setup via ONU webpage | — |
| 62 | POST | `/api/onu/set_onu_wan_mode_dhcp/{{onu_external_id}}` | Set ONU WAN mode to DHCP | `configuration_method`, `ip_protocol`, `ipv6_address_mode`, `ipv6_address`, `ipv6_gateway`, `ipv6_prefix_delegation_mode`, `ipv6_prefix_address` |
| 63 | POST | `/api/onu/set_onu_wan_mode_static_ip/{{onu_external_id}}` | Set ONU WAN mode to Static IP | `ipv4_address`, `subnet_mask`, `gateway`, `dns1`, `dns2`, `configuration_method`, `ip_protocol`, `ipv6_address_mode`, `ipv6_address`, `ipv6_gateway`, `ipv6_prefix_delegation_mode`, `ipv6_prefix_address` |
| 64 | POST | `/api/onu/set_onu_wan_mode_pppoe/{{onu_external_id}}` | Set ONU WAN mode to PPPoE | `username`, `password`, `configuration_method`, `ip_protocol`, `ipv6_address_mode`, `ipv6_address`, `ipv6_gateway`, `ipv6_prefix_delegation_mode`, `ipv6_prefix_address` |
| 65 | POST | `/api/onu/set_onu_wan_configuration_method/{{onu_external_id}}` | Set ONU WAN configuration method | `configuration_method` |
| 66 | POST | `/api/onu/set_onu_wan_ip_version/{{onu_external_id}}` | Set ONU WAN IP version (IPv4 / dual-stack IPv4/IPv6) | `configuration_method`, `ip_protocol`, `ipv6_address_mode`, `ipv6_address`, `ipv6_gateway`, `ipv6_prefix_delegation_mode`, `ipv6_prefix_address` |

## ONU Security Features

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 68 | POST | `/api/onu/enable_ip_dhcp_snooping/{{onu_external_id}}` | Enable ONU IP DHCP-Snooping | — |
| 69 | POST | `/api/onu/disable_ip_dhcp_snooping/{{onu_external_id}}` | Disable ONU IP DHCP-Snooping | — |
| 70 | POST | `/api/onu/enable_dhcp_option82/{{onu_external_id}}` | Enable ONU DHCP Option82 | — |
| 71 | POST | `/api/onu/disable_dhcp_option82/{{onu_external_id}}` | Disable ONU DHCP Option82 | — |
| 72 | POST | `/api/onu/enable_ip_source_guard/{{onu_external_id}}` | Enable ONU IP source-guard | — |
| 73 | POST | `/api/onu/disable_ip_source_guard/{{onu_external_id}}` | Disable ONU IP source-guard | — |
| 74 | POST | `/api/onu/enable_allow_remote_access_to_wan_ip/{{onu_external_id}}` | Enable ONU allow remote access to WAN IP | — |
| 75 | POST | `/api/onu/disable_allow_remote_access_to_wan_ip/{{onu_external_id}}` | Disable ONU allow remote access to WAN IP | — |

## ONU Ethernet Port Modes

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 79 | POST | `/api/onu/set_ethernet_port_lan/{{onu_external_id}}` | Set ethernet port mode to LAN | `ethernet_port`, `dhcp` |
| 80 | POST | `/api/onu/set_ethernet_port_iptv/{{onu_external_id}}` | Set ethernet port mode to IPTV | `ethernet_port`, `dhcp` |
| 81 | POST | `/api/onu/set_ethernet_port_access/{{onu_external_id}}` | Set ethernet port mode to Access | `ethernet_port`, `vlan`, `dhcp` |
| 82 | POST | `/api/onu/set_ethernet_port_hybrid/{{onu_external_id}}` | Set ethernet port mode to Hybrid | `ethernet_port`, `vlan`, `allowed_vlans`, `dhcp` |
| 83 | POST | `/api/onu/set_ethernet_port_trunk/{{onu_external_id}}` | Set ethernet port mode to Trunk | `ethernet_port`, `allowed_vlans`, `dhcp` |
| 84 | POST | `/api/onu/set_ethernet_port_transparent/{{onu_external_id}}` | Set ethernet port mode to Transparent | `ethernet_port`, `dhcp` |
| 85 | POST | `/api/onu/shutdown_ethernet_port/{{onu_external_id}}` | Shutdown ONU ethernet port | `ethernet_port` |

## ONU WiFi Port Modes

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 86 | POST | `/api/onu/set_wifi_port_lan/{{onu_external_id}}` | Set WiFi port mode to LAN | `wifi_port`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 87 | POST | `/api/onu/set_wifi_port_iptv/{{onu_external_id}}` | Set WiFi port mode to IPTV | `wifi_port`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 88 | POST | `/api/onu/set_wifi_port_access/{{onu_external_id}}` | Set WiFi port mode to Access | `wifi_port`, `vlan`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 89 | POST | `/api/onu/set_wifi_port_hybrid/{{onu_external_id}}` | Set WiFi port mode to Hybrid | `wifi_port`, `vlan`, `allowed_vlans`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 90 | POST | `/api/onu/set_wifi_port_trunk/{{onu_external_id}}` | Set WiFi port mode to Trunk | `wifi_port`, `allowed_vlans`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 91 | POST | `/api/onu/set_wifi_port_transparent/{{onu_external_id}}` | Set WiFi port mode to Transparent | `wifi_port`, `dhcp`, `ssid`, `password`, `authentication_mode` |
| 92 | POST | `/api/onu/shutdown_wifi_port/{{onu_external_id}}` | Shutdown ONU WiFi port | `wifi_port` |

## ONU Misc

| # | Method | URL Path | Description | Parameters |
|---|--------|----------|-------------|------------|
| 93 | POST | `/api/onu/change_web_user_pass/{{onu_external_id}}` | Change ONU web user and password | `web_user`, `web_pass` |
| 94 | POST | `/api/onu/enable_iptv/{{onu_external_id}}` | Enable ONU IPTV | `vlan`, `cvlan`, `svlan`, `tag_transform_mode`, `upload_speed_profile_name`, `download_speed_profile_name`, `allowed_macs`, `filtered_macs` |
| 95 | POST | `/api/onu/disable_iptv/{{onu_external_id}}` | Disable ONU IPTV | — |
| 96 | POST | `/api/onu/enable_catv/{{onu_external_id}}` | Enable ONU CATV | — |
| 97 | POST | `/api/onu/bulk_enable_catv` | Enable multiple ONUs CATV | `onus_external_ids` |
| 98 | POST | `/api/onu/disable_catv/{{onu_external_id}}` | Disable ONU CATV | — |
| 99 | POST | `/api/onu/bulk_disable_catv` | Disable multiple ONUs CATV | `onus_external_ids` |

---

## Summary by Category

| Category | GET | POST | Total |
|----------|-----|------|-------|
| System/OLT Management | 6 | 1 | 7 |
| ONU Types | 3 | 1 | 4 |
| Zones & ODBs | 2 | 2 | 4 |
| Speed Profiles & VLANs | 2 | 1 | 3 |
| Billing | 1 | 0 | 1 |
| Unconfigured ONUs | 2 | 0 | 2 |
| ONU Bulk Status/Details | 6 | 0 | 6 |
| ONU Individual Queries | 11 | 0 | 11 |
| ONU Auth & Core Actions | 0 | 9 | 9 |
| ONU Config Updates | 0 | 15 | 15 |
| ONU Mgmt IP | 0 | 3 | 3 |
| ONU TR069 | 0 | 2 | 2 |
| ONU VoIP | 0 | 4 | 4 |
| ONU WAN Config | 0 | 6 | 6 |
| ONU Security Features | 0 | 8 | 8 |
| ONU Ethernet Port Modes | 0 | 7 | 7 |
| ONU WiFi Port Modes | 0 | 7 | 7 |
| ONU Misc (IPTV/CATV/Web) | 0 | 8 | 8 |
| **TOTAL** | **33** | **74** | **107** |
