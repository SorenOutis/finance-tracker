import type { ChartOptions } from 'chart.js';
import { ref, computed } from 'vue';

export function useChartDefaults() {
    const isDark = ref(false);

    // Check for dark mode class
    const updateDarkMode = () => {
        isDark.value = document.documentElement.classList.contains('dark');
    };

    // Watch for theme changes
    if (typeof window !== 'undefined') {
        updateDarkMode();
        const observer = new MutationObserver(updateDarkMode);
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
    }

    // Chart colors matching the warm light palette
    const chartColors = {
        teal: '#56604d',
        tealMuted: 'rgba(86, 96, 77, 0.15)',
        azure: '#6b7062',
        azureMuted: 'rgba(107, 112, 98, 0.14)',
        amber: '#b3b8a5',
        amberMuted: 'rgba(179, 184, 165, 0.25)',
        slate: '#8a927c',
        slateMuted: 'rgba(138, 146, 124, 0.15)',
        gain: '#2f3529',
        gainMuted: 'rgba(47, 53, 41, 0.12)',
        loss: '#b93a36',
        lossMuted: 'rgba(185, 58, 54, 0.12)',
        grid: '#dcd5c3',
        tick: '#6b7062',
    };

    // Theme-aware colors
    const themeColors = computed(() => ({
        text: isDark.value ? '#c3c2b1' : '#6b7062',
        lightText: isDark.value ? '#c3c2b1' : '#6b7062',
        bgCard: isDark.value ? '#0c0c0c' : '#fbf9f2',
        grid: isDark.value
            ? 'rgba(195, 194, 177, 0.16)'
            : 'rgba(107, 112, 98, 0.16)',
        tooltipBg: isDark.value ? '#0c0c0c' : '#2f3529',
        tooltipText: '#f8eddc',
    }));

    // Build options with theme colors
    const getChartOptions = () => {
        const tc = themeColors.value;
        return {
            common: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index' as const,
                    intersect: false,
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom' as const,
                        labels: {
                            usePointStyle: true,
                            padding: 15,
                            font: {
                                size: 12,
                                weight: 'bold',
                            },
                            color: tc.text,
                        },
                    },
                    tooltip: {
                        backgroundColor: tc.tooltipBg,
                        titleColor: tc.tooltipText,
                        bodyColor: tc.tooltipText,
                        borderColor: isDark.value ? '#262626' : '#dcd5c3',
                        borderWidth: 1,
                        cornerRadius: 8,
                        padding: 12,
                        titleFont: {
                            size: 12,
                            weight: 'bold',
                        },
                        bodyFont: {
                            size: 11,
                        },
                    },
                    filler: {
                        propagate: true,
                    },
                },
                animation: {
                    duration: 750,
                    easing: 'easeInOutQuart' as const,
                },
            },
            lineSpecific: {
                scales: {
                    y: {
                        type: 'linear' as const,
                        beginAtZero: true,
                        ticks: {
                            color: tc.text,
                            callback: function (value: any) {
                                if (typeof value === 'number') {
                                    return (
                                        '$' +
                                        value.toLocaleString('en-US', {
                                            minimumFractionDigits: 0,
                                            maximumFractionDigits: 0,
                                        })
                                    );
                                }
                                return value;
                            },
                        },
                        grid: {
                            color: tc.grid,
                            drawBorder: false,
                        },
                    },
                    x: {
                        ticks: {
                            color: tc.text,
                        },
                        grid: {
                            display: false,
                            drawBorder: false,
                        },
                    },
                },
            },
            barSpecific: {
                indexAxis: 'x' as const,
                scales: {
                    y: {
                        type: 'linear' as const,
                        beginAtZero: true,
                        ticks: {
                            color: tc.text,
                            callback: function (value: any) {
                                if (typeof value === 'number') {
                                    return (
                                        '$' +
                                        value.toLocaleString('en-US', {
                                            minimumFractionDigits: 0,
                                            maximumFractionDigits: 0,
                                        })
                                    );
                                }
                                return value;
                            },
                        },
                        grid: {
                            color: tc.grid,
                            drawBorder: false,
                        },
                    },
                    x: {
                        ticks: {
                            color: tc.text,
                        },
                        grid: {
                            display: false,
                            drawBorder: false,
                        },
                    },
                },
            },
            doughnutSpecific: {
                plugins: {
                    legend: {
                        position: 'bottom' as const,
                        labels: {
                            usePointStyle: true,
                            padding: 10,
                            font: {
                                size: 12,
                                weight: 'bold',
                            },
                            color: tc.text,
                        },
                    },
                    tooltip: {
                        backgroundColor: tc.tooltipBg,
                        titleColor: tc.tooltipText,
                        bodyColor: tc.tooltipText,
                        borderColor: isDark.value ? '#262626' : '#dcd5c3',
                        borderWidth: 1,
                        cornerRadius: 8,
                        padding: 12,
                        callbacks: {
                            label: function (context: any) {
                                let label = context.label || '';
                                if (context.parsed) {
                                    label +=
                                        ': $' +
                                        context.parsed.toLocaleString('en-US', {
                                            minimumFractionDigits: 0,
                                            maximumFractionDigits: 0,
                                        });
                                }
                                return label;
                            },
                        },
                    },
                },
            },
        };
    };

    // Computed options that rebuild when theme changes
    const lineChartOptions = computed((): ChartOptions<'line'> => {
        const opts = getChartOptions();
        return {
            ...opts.common,
            ...opts.lineSpecific,
        } as ChartOptions<'line'>;
    });

    const barChartOptions = computed((): ChartOptions<'bar'> => {
        const opts = getChartOptions();
        return {
            ...opts.common,
            ...opts.barSpecific,
        } as ChartOptions<'bar'>;
    });

    const doughnutChartOptions = computed((): ChartOptions<'doughnut'> => {
        const opts = getChartOptions();
        return {
            responsive: true,
            maintainAspectRatio: false,
            ...opts.doughnutSpecific,
            animation: {
                duration: 750,
                easing: 'easeInOutQuart' as const,
            },
        } as ChartOptions<'doughnut'>;
    });

    return {
        chartColors,
        themeColors,
        lineChartOptions,
        barChartOptions,
        doughnutChartOptions,
        isDark,
        updateDarkMode,
    };
}
