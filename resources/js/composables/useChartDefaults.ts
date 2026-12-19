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
    teal: '#2f9a78',
    tealMuted: 'rgba(47, 154, 120, 0.12)',
    azure: '#55605b',
    azureMuted: 'rgba(85, 96, 91, 0.12)',
    amber: '#7fa99b',
    amberMuted: 'rgba(127, 169, 155, 0.15)',
    slate: '#8a928c',
    slateMuted: 'rgba(138, 146, 140, 0.12)',
    gain: '#2f9a78',
    gainMuted: 'rgba(47, 154, 120, 0.12)',
    loss: '#d05a55',
    lossMuted: 'rgba(208, 90, 85, 0.12)',
    grid: '#dfe2dc',
    tick: '#5f6662',
  }

  // Theme-aware colors
  const themeColors = computed(() => ({
    text: isDark.value ? '#9aa39d' : '#5f6662',
    lightText: isDark.value ? '#9aa39d' : '#5f6662',
    bgCard: isDark.value ? '#161a18' : '#ffffff',
    grid: isDark.value ? 'rgba(154, 163, 157, 0.16)' : 'rgba(95, 102, 98, 0.16)',
    tooltipBg: isDark.value ? '#161a18' : '#16181a',
    tooltipText: '#eef1ed',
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
            borderColor: isDark.value ? '#2a312d' : '#dfe2dc',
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
            borderColor: isDark.value ? '#2a312d' : '#dfe2dc',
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
