/**
 * Entry ApexCharts modular (tree-shakeable) — hanya memuat tipe chart dan fitur
 * yang dipakai Dashboard (bar/column, line, dan legend) agar bundle chart jauh
 * lebih kecil dibanding import `react-apexcharts` penuh.
 */
import "apexcharts/bar";
import "apexcharts/line";
import "apexcharts/features/legend";

export { default } from "react-apexcharts/core";
