function threeDot(str) {
    if (str.length <= 3) {
        return str;
    } else {
        var str1 = str.substring(0, 3);
        str1 += '...';
        return str1;
    }
}
function top1(params) {
    var legendData = params.legendData; //图例
    var indicator =  params.indicator;
    var dataArr = [{
        value: params.indicatorMax,
        name: legendData[0],
        itemStyle: {
            normal: {
                lineStyle: {
                    color: '#4A99FF',
                    // shadowColor: '#4A99FF',
                    // shadowBlur: 10,
                },
                shadowColor: '#4A99FF',
                shadowBlur: 8,
            },
        },
        areaStyle: {
            normal: { // 单项区域填充样式
                color: {
                    type: 'linear',
                    x: 0, //右
                    y: 0, //下
                    x2: 1, //左
                    y2: 1, //上
                    colorStops: [{
                        offset: 0,
                        color: '#4A99FF'
                    }, {
                        offset: 0.5,
                        color: 'rgba(0,0,0,0)'
                    }, {
                        offset: 1,
                        color: '#4A99FF'
                    }],
                    globalCoord: false
                },
                opacity: 1 // 区域透明度
            }
        }
    },
        {
            value: [3200, 3000, 3400, 2000, 3900, 2000],
            name: legendData[1],
            itemStyle: {
                normal: {
                    lineStyle: {
                        color: '#4BFFFC',
                        // shadowColor: '#4BFFFC',
                        // shadowBlur: 10,
                    },
                    shadowColor: '#4BFFFC',
                    shadowBlur: 8,
                },
            },
            areaStyle: {
                normal: { // 单项区域填充样式
                    color: {
                        type: 'linear',
                        x: 0, //右
                        y: 0, //下
                        x2: 1, //左
                        y2: 1, //上
                        colorStops: [{
                            offset: 0,
                            color: '#4BFFFC'
                        }, {
                            offset: 0.5,
                            color: 'rgba(0,0,0,0)'
                        }, {
                            offset: 1,
                            color: '#4BFFFC'
                        }],
                        globalCoord: false
                    },
                    opacity: 1 // 区域透明度
                }
            }
        }
    ];
    var colorArr = ['#4A99FF', '#4BFFFC']; //颜色
    option = {
        color: colorArr,
        legend: {
            icon: 'circle',
            data: legendData,
            bottom: 5,
            // left: 0,
            x: 'center',
            itemWidth: 6,  // 缩小图例图标
            itemHeight: 6,
            itemGap: 6,
            textStyle: {
                fontSize: 10,  // 缩小字体
                color: '#ade3ff',
            },
        },
        // tooltip: {
        //     trigger: 'item', // 雷达图通常用 'item'
        //     formatter: function (params) {
        //         // params 是一个对象，包含当前数据项的信息
        //         let tipContent = `${params.name}<br>`; // 数据项名称（如"小型车"）

        //         // 判断 value 是否是数组（雷达图的多维数据）
        //         if (Array.isArray(params.value)) {
        //             params.value.forEach((value, index) => {
        //                 // 通过 indicator 数组获取对应的指标文本（如"车辆数"）
        //                 let indicatorName = indicator[index]?.text || `指标${index}`;
        //                 tipContent += `${indicatorName}: ${value}<br>`;
        //             });
        //         } else {
        //             // 如果 value 不是数组，直接显示
        //             tipContent += `数值: ${params.value}`;
        //         }
        //         return tipContent;
        //     }
        // },
        radar: {
            center: ['50%', '50%'],  // 确保居中
            radius: '40%',  // 缩小雷达图半径
            name: {
                formatter: function (name) {
                    // // 使用换行逻辑，这里以8个字符换行为例
                    // let lines = [];
                    // let line = '';
                    // for (let i = 0; i < name.length; i++) {
                    //     line += name[i];
                    //     if (line.length >= 8) {
                    //         lines.push(line);
                    //         line = '';
                    //     }
                    // }
                    // if (line) lines.push(line);

                    // // 使用富文本，每一行都应用样式a
                    // return lines.map(line => `{a|${line}}`).join('\n');
                    // var displayName = threeDot(params.name)
                    // return displayName + '\n' + percent + '次数';
                    return name.replace(/\（/, '\n（');
                },
                textStyle: {
                    rich: {
                        a: {
                            align: 'left',
                            color: '#8999cd',
                            fontSize: 10,
                            // 如果需要调整行高，可以设置lineHeight
                            lineHeight: 12
                        }
                    }
                }
            },
            axisName: {
                // 调整name与雷达图坐标轴的距离，确保左对齐有足够空间
                padding: [3, 10]
            },
            indicator: indicator,
            splitArea: {
                show: true,
                areaStyle: {
                    color: ['rgba(255,255,255,0)', 'rgba(255,255,255,0)'],
                }
            },
            axisLine: {
                lineStyle: {
                    color: '#8999cd'
                }
            },
            splitLine: {
                lineStyle: {
                    color: '#153269',
                    width: 1,
                }
            },
        },
        title: {
            text: '回收上链综合打分体系',
            top: 10,
            // textAlign: "center",
            left: "center",
            textStyle: {
                color: '#8999cd',
                fontSize: 11,
                fontWeight: '400'
            }
        },
        series: [{
            type: 'radar',
            symbolSize: 6,  // 缩小数据点
            data: dataArr,
            label: {                    // 单个拐点文本的样式设置                            
                normal: {
                    show: true,             // 单个拐点文本的样式设置。[ default: false ]
                    position: 'top',        // 标签的位置。[ default: top ]
                    distance: 1,            // 距离图形元素的距离。当 position 为字符描述值（如 'top'、'insideRight'）时候有效。[ default: 5 ]
                    color: '#6692e2',          // 文字的颜色。如果设置为 'auto'，则为视觉映射得到的颜色，如系列色。[ default: "#fff" ]
                    fontSize: 10,           // 文字的字体大小
                    formatter:function(params) {
                        return params.value;
                    }
                }
            },
        }],
        grid: {  // 添加grid控制整体布局
            top: '15%',
            right: '10%',
            bottom: '15%',
            left: '10%',
            containLabel: true
        },
    };
    var top1 = echarts.init(document.getElementById('top1'));
    top1.setOption(option);
}