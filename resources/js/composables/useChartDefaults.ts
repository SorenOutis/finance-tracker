import type { ChartOptions } from 'chart.js'
import { ref, computed } from 'vue'

export function useChartDefaults() {
  const isDark = ref(false)

  // Check for dark mode class
  const updateDarkMode = () => {
    isDark.value = document.documentElement.classList.contains('dark')
  }

  // Watch for theme changes
  if (typeof window !== 'undefined') {
    updateDarkMode()
    const observer = new MutationObserver(updateDarkMode)
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
  }

  // Chart colors using OKLCH
  const chartColors = {
    teal: '#6d7767',
    tealMuted: 'rgba(109, 119, 103, 0.15)',
    azure: '#4f5e4e',
    azureMuted: 'rgba(79, 94, 78, 0.12)',
    amber: '#a9ac9b',
    amberMuted: 'rgba(169, 172, 155, 0.2)',
    slate: '#8c9282',
    slateMuted: 'rgba(140, 146, 130, 0.12)',
    gain: '#6d7767',
    gainMuted: 'rgba(109, 119, 103, 0.15)',
    loss: '#b93a36',
    lossMuted: 'rgba(185, 58, 54, 0.12)',
    grid: '#d6d2c1',
    tick: '#6d7767',
  }

  // Theme-aware colors
  const themeColors = computed(() => ({
    text: isDark.value ? '#c3c2b1' : '#6d7767',
    lightText: isDark.value ? '#c3c2b1' : '#6d7767',
    bgCard: isDark.value ? '#0c0c0c' : '#fff6e5',
    grid: isDark.value ? 'rgba(195, 194, 177, 0.16)' : 'rgba(109, 119, 103, 0.16)',
    tooltipBg: isDark.value ? '#0c0c0c' : '#3c4d3d',
    tooltipText: '#f8eddc',
  }))

  // Build options with theme colors
  const getChartOptions = () => {
    const tc = themeColors.value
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
            borderColor: isDark.value ? '#262626' : '#d6d2c1',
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
                  return '$' + value.toLocaleString('en-US', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0,
                  })
                }
                return value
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
                  return '$' + value.toLocaleString('en-US', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0,
                  })
                }
                return value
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
            borderColor: isDark.value ? '#262626' : '#d6d2c1',
            borderWidth: 1,
            cornerRadius: 8,
            padding: 12,
            callbacks: {
              label: function (context: any) {
                let label = context.label || ''
                if (context.parsed) {
                  label += ': $' + context.parsed.toLocaleString('en-US', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0,
                  })
                }
                return label
              },
            },
          },
        },
      },
    }
  }

  // Computed options that rebuild when theme changes
  const lineChartOptions = computed((): ChartOptions<'line'> => {
    const opts = getChartOptions()
    return {
      ...opts.common,
      ...opts.lineSpecific,
    } as ChartOptions<'line'>
  })

  const barChartOptions = computed((): ChartOptions<'bar'> => {
    const opts = getChartOptions()
    return {
      ...opts.common,
      ...opts.barSpecific,
    } as ChartOptions<'bar'>
  })

  const doughnutChartOptions = computed((): ChartOptions<'doughnut'> => {
    const opts = getChartOptions()
    return {
      responsive: true,
      maintainAspectRatio: false,
      ...opts.doughnutSpecific,
      animation: {
        duration: 750,
        easing: 'easeInOutQuart' as const,
      },
    } as ChartOptions<'doughnut'>
  })

  return {
    chartColors,
    themeColors,
    lineChartOptions,
    barChartOptions,
    doughnutChartOptions,
    isDark,
    updateDarkMode,
  }
}
