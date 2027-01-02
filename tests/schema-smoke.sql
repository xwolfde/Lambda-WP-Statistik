-- Nur in einem leeren Testschema nach docs/schema.sql ausführen.
START TRANSACTION;
INSERT INTO tenants (id, name) VALUES (1, 'Test');
INSERT INTO installations VALUES (1, 1, 'Test', 'Europe/Berlin');
INSERT INTO devices VALUES (1, 1, 1, 'Test');
INSERT INTO measurement_series VALUES (1, 1, 1, 'Test', 'example');
INSERT INTO hourly_metrics (
    tenant_id, device_id, series_id, hour_utc, calc_version, quality_flags,
    observed_s, heat_s, electric_s, paired_s, heat_positive_ws, heat_negative_ws,
    electric_ws, paired_heat_ws, paired_electric_ws, compressor_valid_s,
    compressor_on_s, compressor_starts, state_valid_s, defrost_s,
    defrost_starts, dhw_valid_s, dhw_charge_s, dhw_starts, alarm_valid_s,
    alarm_s, alarm_starts, ambient_s, ambient_sum_x100s, ambient_min_x100,
    ambient_max_x100, flow_s, flow_sum_x100s, flow_min_x100, flow_max_x100,
    return_s, return_sum_x100s, return_min_x100, return_max_x100,
    spread_s, spread_sum_x100s, spread_min_x100, spread_max_x100,
    circuit_flow_s, circuit_flow_sum_x100s, circuit_flow_min_x100,
    circuit_flow_max_x100, circuit_target_s, circuit_target_sum_x100s,
    circuit_target_min_x100, circuit_target_max_x100, circuit_error_s,
    circuit_error_sum_x100s, circuit_error_min_x100, circuit_error_max_x100,
    dhw_top_s, dhw_top_sum_x100s, dhw_top_min_x100, dhw_top_max_x100,
    dhw_bottom_s, dhw_bottom_sum_x100s, dhw_bottom_min_x100, dhw_bottom_max_x100,
    buffer_top_s, buffer_top_sum_x100s, buffer_top_min_x100, buffer_top_max_x100,
    buffer_bottom_s, buffer_bottom_sum_x100s, buffer_bottom_min_x100,
    buffer_bottom_max_x100, cop_s, cop_sum_x100s, cop_min_x100, cop_max_x100,
    modulation_s, modulation_sum_x100s, modulation_min_x100, modulation_max_x100
) VALUES
    (1, 1, 1, '2000-01-01 00:00:00', 1, 0, 3600, 3600, 3600, 3600, 14400000, 0, 3600000, 14400000, 3600000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 3600, -810000, -300, -150, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL),
    (1, 1, 1, '2000-01-01 01:00:00', 1, 1, 1800, 1800, 900, 900, 3600000, -900000, 1800000, 900000, 1800000, 0, 0, 0, 1800, 300, 1, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL),
    (1, 1, 1, '2000-01-01 02:00:00', 1, 1, 60, 60, 60, 60, 0, -60000, 0, -60000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL),
    (1, 1, 1, '2000-01-01 03:00:00', 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL, 0, 0, NULL, NULL);
-- Erwartet je Stunde: AZ 4 / 0.5 / NULL / NULL, erstes Temperaturmittel -2.25.
SELECT hour_utc, work_ratio, ambient_avg, net_heat_kwh, defrost_minutes
FROM hourly_kpis WHERE tenant_id = 1 AND device_id = 1 AND series_id = 1
ORDER BY hour_utc;
-- Erste zwei Stunden: 17/6 = 2.8333..., gemeinsame Abdeckung 62.5 Prozent.
SELECT SUM(paired_heat_ws) * 1.0 / NULLIF(SUM(paired_electric_ws), 0) AS work_ratio,
       SUM(paired_s) / 7200.0 AS paired_coverage
FROM hourly_metrics WHERE tenant_id = 1 AND device_id = 1 AND series_id = 1
  AND hour_utc >= '2000-01-01 00:00:00' AND hour_utc < '2000-01-01 02:00:00';
ROLLBACK;
