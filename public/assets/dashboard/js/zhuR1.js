function legendFormatter(name) {
    // 每4个字符换行
    const formattedName = name.replace(/(.{5})/g, '$1\n');
    // 如果超过12个字符，显示省略号
    if (name.length > 5) {
        return name.substring(0, 5) + '...';
    }
    return formattedName;
}
function zhuR1(params) {
    // Generate data
    var category = params.category;
    var dottedBase = [];
    var lineData = params.lineData;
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
        textStyle: {
            fontSize: 10 // 全局默认字体大小
        },
        title: {
            text: params.title,
            x: 'center',
            y: 0,
            textStyle: {
                color: '#8999cd',
                fontSize: 11,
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
            data: ['累计上链总重量', '平均线'],
            textStyle: {
                color: '#8999cd',
                fontSize: 10,
                fontWeight: '400'
            },
            itemWidth: 10,  // 按比例缩放图例标记宽度
            itemHeight: 10, // 按比例缩放图例标记高度
            itemGap: 10,     // 按比例缩放图例间隔
            bottom: 0,
            // formatter: function (name) {
            //     return name.length > 4 ? name.slice(0, 4) + "..." : name;
            // },
            tooltip: {
                show: true
            }
        },
        // 通过grid控制图表主体区域的位置和大小
        grid: {
            left: '1%',
            right: '1%',
            bottom: '10%',
            containLabel: true,
            // show:'true',
            // borderWidth:'0'
        },

        // grid: {
        //     x: '13%',
        //     width: '78%',
        //     y: '12%',
        // },
        xAxis: {
            data: category,
            axisLine: {
                lineStyle: {
                    color: '#8999cd'
                }
            },
            axisLabel: {
                fontSize: 10
            },
            axisTick: {
                show: false,
            },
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

        series: [{
            name: '累计上链总重量',
            type: 'line',
            smooth: true,
            showAllSymbol: true,
            symbol: 'emptyCircle',
            symbolSize: 4,
            yAxisIndex: 1,
            itemStyle: {
                normal: {
                    color: '#1139a6'
                },
            },
            data: lineData
        },

        {
            name: '平均线',
            type: 'bar',
            barWidth: 6,
            itemStyle: {
                normal: {
                    barBorderRadius: 3,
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
    var tuR1 = echarts.init(document.getElementById('tuR1'));
    tuR1.setOption(option);
}