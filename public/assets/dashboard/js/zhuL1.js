function legendFormatter(name) {
    // 每4个字符换行
    const formattedName = name.replace(/(.{5})/g, '$1\n');
    // 如果超过12个字符，显示省略号
    if (name.length > 5) {
        return name.substring(0, 5) + '...';
    }
    return formattedName;
}
function zhuL1(params) {
    // Generate data
    var category = params.category;
    var dottedBase = [];
    var lineData = params.completion_rate;
    var barData = params.completed_tasks;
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
                fontSize: 10,
                fontWeight: 'normal',
            },

        },
        // backgroundColor: '#22242fff',
        tooltip: {
            trigger: 'axis',
            backgroundColor: 'rgba(255,255,255,0.4)',
            axisPointer: {
                type: 'shadow',
                label: {
                    show: true,
                    backgroundColor: '#7B7DDC'
                }
            }
        },
        legend: {
            data: ['回收链完成率', '已采集上链数量', '待采集上链数量',],
            textStyle: {
                color: '#8999cd',
                fontSize: 10,
                fontWeight: '400',
                // rich: {      // 使用 rich 定义多行样式
                //     a: {
                //         width: 100,      // 每行最大宽度
                //         overflow: 'break' // 自动换行
                //     }
                // }
            },
            itemWidth: 8,  // 按比例缩放图例标记宽度
            itemHeight: 8, // 按比例缩放图例标记高度
            itemGap: 8,     // 按比例缩放图例间隔
            bottom: 0,
            formatter: function (name) {
                return name.length > 4 ? name.slice(0, 4) + "..." : name;
            },
            tooltip: {
                show: true
            }
        },
        // 通过grid控制图表主体区域的位置和大小
        // grid: {
        //     left: '5%',    // 左侧留白
        //     right: '5%',   // 右侧留白
        //     top: '10%',    // 顶部留白
        //     bottom: '10%', // 底部留白
        //     containLabel: true // 包含坐标轴的标签
        // },
        grid: {
            left: '1%',
            right: '1%',
            bottom: '10%',
            containLabel: true,
            // show:'true',
            // borderWidth:'0'
        },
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
            name: '增量设备贯通情况',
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
            name: '已采集上链数量',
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

            {
                name: '待采集上链数量',
                type: 'bar',
                barWidth: 6,
                itemStyle: {
                    normal: {
                        barBorderRadius: 3,
                        color: new echarts.graphic.LinearGradient(
                            0, 0, 0, 1,
                            [
                                { offset: 0, color: '#3EACE5' },
                                { offset: 1, color: '#1139a6' }
                            ]
                        )
                    }
                },
                data: rateData
            }]
    };

    var mytu4 = echarts.init(document.getElementById('tu1'));
    mytu4.setOption(option);
    // // 响应窗口大小变化
    // window.addEventListener('resize', function() {
    //     echarts.resize();
    // });
}
