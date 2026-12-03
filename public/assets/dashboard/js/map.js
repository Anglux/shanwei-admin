function mapData(mapDataParams) {
    console.log('mapDataParams', mapDataParams)
    // 基于准备好的dom，初始化echarts实例
    var myChart = echarts.init(document.getElementById('DiTu1'));
    // 数据存储
    var geoJson = { features: [] };
    var parentInfo = [];

    // 从传入的参数中获取数据，如果没有则使用空数组作为默认值
    var fullMapData =  mapDataParams ? mapDataParams.fullMapData : [];
    console.log('fullMapData', fullMapData)
    // 根据传入参数决定显示的数据
    var currentMapData = [];
    var currentCode = 100000; // 默认全国

    if (mapDataParams?.cityCode !== "100000") {
        // 如果传入了参数，显示对应的省份
        currentCode = mapDataParams.cityCode;
        currentMapData = mapDataParams.currentMapData;
        // currentMapData = fullMapData.filter(item => item.cityCode === currentCode);
        parentInfo.push({
            cityName: mapDataParams.name,
            level: 'province',
            code: currentCode
        });
    } else {
        // 没有传入参数，显示全国
        currentMapData = fullMapData;
        parentInfo.push({
            cityName: '全国',
            level: 'china',
            code: currentCode
        });

    }

    // 初始化地图
    getGeoJson(currentCode);

    // 获取地理数据
    function getGeoJson(adcode) {
        AMapUI.loadUI(['geo/DistrictExplorer'], DistrictExplorer => {
            var districtExplorer = new DistrictExplorer();
            districtExplorer.loadAreaNode(adcode, function (error, areaNode) {
                if (error) {
                    console.error(error);
                    return;
                }
                let Json = areaNode.getSubFeatures();
                if (Json.length > 0) {
                    geoJson.features = Json;
                } else if (Json.length === 0) {
                    geoJson.features = geoJson.features.filter(item => item.properties.adcode == adcode);
                    if (geoJson.features.length === 0) return;
                }
                initEchartMap(currentMapData);
            });
        });
    }

    // 渲染echarts地图
    function initEchartMap(mapData) {
        // 注册地图
        if (parentInfo.length === 1 && parentInfo[0].code === 100000) {
            echarts.registerMap('china', geoJson);
        } else {
            echarts.registerMap('map', geoJson);
        }

        var min = 1;
        var max = 10000;
        if (mapData.length === 1) {
            min = 0;
        }

        // 更新标题 - 这里需要确保页面有.title元素
        var titleElement = document.querySelector('.title');
        if (titleElement) {
            titleElement.textContent = parentInfo[parentInfo.length - 1].cityName + '游客来源';
        }

        // 配置选项
        var options = {
            backgroundColor: 'transparent',
            tooltip: {
                trigger: 'item',
                formatter: function (p) {
                    console.log('111111111',p)
                    if (p.name == '南海诸岛') return;
                    let val = p.value;
                    if (window.isNaN(val)) {
                        val = 0;
                    }
                    return "<div style='text-align:left'>" + p.name + "<br />采集次数：" + val.toFixed(0) + '次</div>';
                }
            },
            geo: {
                map: parentInfo[0].code === 100000 ? 'china' : 'map',
                zoom: parentInfo[0].code === 100000 ? 1 : 1,
                roam: false,
                center: parentInfo[0].code === 100000 ? [104.0, 37.5] : false,
                label: {
                    normal: {
                        show: true,
                        color: "rgb(249, 249, 249)",
                        formatter: p => {
                            switch (p.name) {
                                case '内蒙古自治区': return "内蒙古";
                                case '西藏自治区': return "西藏";
                                case '新疆维吾尔自治区': return "新疆";
                                case '宁夏回族自治区': return "宁夏";
                                case '广西壮族自治区': return "广西";
                                case '香港特别行政区': return "香港";
                                case '澳门特别行政区': return "澳门";
                                default: return p.name;
                            }
                        }
                    },
                    emphasis: {
                        show: true,
                        color: '#FFF',
                    }
                },
                itemStyle: {
                    normal: {
                        areaColor: '#023677',
                        borderColor: '#1180c7',
                    },
                    emphasis: {
                        areaColor: '#4499d0',
                    }
                },
            },
            visualMap: {
                show: parentInfo[0].code === 100000, // 只在显示全国时显示visualMap
                min: min,
                max: max,
                left: '3%',
                bottom: '10%',
                calculable: true,
                seriesIndex: [0],
                inRange: {
                    color: ['#04387b','transparent']
                },
                textStyle: {
                    color: '#24CFF4'
                },
                orient: 'vertical'
            },
            series: [{
                name: '游客来源',
                type: 'map',
                geoIndex: 0,
                map: parentInfo[0].code === 100000 ? 'china' : 'map',
                roam: false,
                zoom: 1.1,
                label: {
                    normal: {
                        show: false,
                    },
                    emphasis: {
                        show: false,
                    }
                },
                data: mapData,
            }]
        };

        myChart.setOption(options, true);
        myChart.hideLoading();
    }

    // 窗口大小变化时重绘图表
    window.addEventListener('resize', function () {
        myChart.resize();
    });
}