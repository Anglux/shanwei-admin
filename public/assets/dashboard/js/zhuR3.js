function legendFormatter(name) {
    // 每4个字符换行
    const formattedName = name.replace(/(.{5})/g, '$1\n');
    // 如果超过12个字符，显示省略号
    if (name.length > 5) {
        return name.substring(0, 5) + '...';
    }
    return formattedName;
}
function zhuR3(params) {
    // Generate data
    var category = params.category;
    var dottedBase = [];
    var lineData = [];
    var barData = params.barData;
    var rateData = [];

    for (var i = 0; i < 33; i++) {
        // var date = i+2001;
        // category.push(date)
        var rate = barData[i] / lineData[i];
        rateData[i] = rate.toFixed(2);
    }


    // option
    option = {
        title: {
            text: params.title,
            x: 'center',
            y: 0,
            textStyle: {
                color: '#8999cd',
                fontSize: 12,
                fontWeight: 'normal',
            },

        },
        // backgroundColor: '#191E40',
        tooltip: {
            trigger: 'axis',
            backgroundColor: 'rgba(255,255,255,0.1)',
            axisPointer: {
                type: 'shadow',
                label: {
                    show: true,
                    backgroundColor: '#7B7DDC'
                }
            }
        },
        legend: {
            data: [params.title],
            textStyle: {
                color: '#B4B4B4'
            },
            textStyle: {
                color: '#8999cd',
                fontSize: 10,
                fontWeight: '400'
            },
            // top:'7%',
            itemWidth: 8,  // 按比例缩放图例标记宽度
            itemHeight: 8, // 按比例缩放图例标记高度
            itemGap: 8,     // 按比例缩放图例间隔
            bottom: 0,
            // formatter: function (name) {
            //     return name.length > 5 ? name.slice(0, 5) + "..." : name;
            // },
        },
        grid: {
            left: '1%',    // 左侧留白
            right: '1%',   // 右侧留白
            // top: '15%',    // 顶部留白
            bottom: '15%', // 底部留白
            containLabel: true // 包含坐标轴的标签
        },
        xAxis: {
            data: category,
            axisLine: {
                lineStyle: {
                    color: '#8999cd'
                }
            },
            axisTick: {
                show: false,
            },
            axisLabel: {
                fontSize: 10,
            }
        },
        yAxis: [{

            splitLine: { show: false },
            axisLine: {
                lineStyle: {
                    color: '#8999cd',
                }
            },

            axisLabel: {
                fontSize: 10,
                formatter: '{value} ',
            }
        },
        {

            splitLine: { show: false },
            axisLine: {
                lineStyle: {
                    color: '#8999cd',
                }
            },
            axisLabel: {
                fontSize: 10,
                formatter: '{value} ',
            }
        }],

        series: [
        //     {
        //     name: '贯通率',
        //     type: 'line',
        //     smooth: true,
        //     showAllSymbol: true,
        //     symbol: 'emptyCircle',
        //     symbolSize: 6,
        //     yAxisIndex: 1,
        //     itemStyle: {
        //         normal: {
        //             color: '#1139a6'
        //         },
        //     },
        //     data: rateData
        // },

        {
            name:  params.title,
            type: 'bar',
            barWidth: 10,
            itemStyle: {
                normal: {
                    barBorderRadius: 5,
                    color: new echarts.graphic.LinearGradient(
                        0, 0, 0, 1,
                        [
                            { offset: 0, color: '#1139a6' },
                            { offset: 1, color: '#3EACE5' }
                        ]
                    )
                }
            },
            data: barData
        },

            // {
            //     name: '计划贯通',
            //     type: 'bar',
            //     barGap: '-100%',
            //     barWidth: 10,
            //     itemStyle: {
            //         normal: {
            //             barBorderRadius: 5,
            //             color: new echarts.graphic.LinearGradient(
            //                 0, 0, 0, 1,
            //                 [
            //                     {offset: 0, color: 'rgba(156,107,211,0.5)'},
            //                     {offset: 0.2, color: 'rgba(156,107,211,0.3)'},
            //                     {offset: 1, color: 'rgba(156,107,211,0)'}
            //                 ]
            //             )
            //         }
            //     },
            //     z: -12,

            //     data: lineData
            // }, 
        ]
    };

    var tuR3 = echarts.init(document.getElementById('tuR3'));
    tuR3.setOption(option);
}