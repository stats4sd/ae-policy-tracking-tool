<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The default list of priority actions. Each new assessment gets a copy of it.
 *
 * The published tracker has 22 priority actions: 4.4 and 4.5 of the earlier list are one action, 4.5.
 * Deleting the list is safe for assessments: they hold their own copies. Run this deliberately.
 */
class DefaultPriorityActionsTableSeeder extends Seeder
{
    public function run()
    {
        \DB::table('default_priority_actions')->delete();

        \DB::table('default_priority_actions')->insert([
            [
                'code' => '1.1',
                'number' => 1,
                'short_name' => 'Promote integration of AE approaches in policies and plans',
                'name' => 'Promote the integration of agroecological approaches in policies and plans that address agriculture and food system challenges in the local context by strengthening the resilience of food systems.',
                'recommendation_id' => 1,
            ],
            [
                'code' => '1.2',
                'number' => 2,
                'short_name' => 'Strengthen public policies (markets)',
                'name' => 'Strengthen public policies to harness market mechanisms to enable sustainable agriculture and food systems by considering economic, environmental, and social, including public health, externalities, trade-offs and synergies. ',
                'recommendation_id' => 1,
            ],
            [
                'code' => '1.3',
                'number' => 3,
                'short_name' => 'Enhance cross-sectoral policy coherence',
                'name' => 'Enhance policy coherence and coordination of agroecological approaches across sectors such as health, agriculture, environment, trade, and finance, which impact food systems and nutrition outcomes. ',
                'recommendation_id' => 1,
            ],
            [
                'code' => '1.4',
                'number' => 4,
                'short_name' => 'Strengthen policies to address gender inequality',
                'name' => 'Strengthen policies, programmes and actions that address root causes of gender inequality, in particular laws and policies to support inter alia equal access to natural resources, finance and public services, respecting and protecting women\'s knowledge.',
                'recommendation_id' => 1,
            ],
            [
                'code' => '2.1',
                'number' => 1,
                'short_name' => 'Encourage data collection and analysis at national level',
                'name' => 'Encourage data collection and analysis at national level, documentation of lessons learned and information sharing at all levels to support evaluation of the performance of agroecological approaches.',
                'recommendation_id' => 2,
            ],
            [
                'code' => '2.2',
                'number' => 2,
                'short_name' => 'Holistic assessments',
                'name' => 'Undertake holistic assessments of employment conditions, dietary diversity, nutritional outcomes, women\'s empowerment, and income stability. ',
                'recommendation_id' => 2,
            ],
            [
                'code' => '2.3',
                'number' => 3,
                'short_name' => 'Assess and document the contribution of agroecology to FSN',
                'name' => 'Assess and document the contribution of agroecology to FSN at national and global levels, working in collaboration with member countries. ',
                'recommendation_id' => 2,
            ],
            [
                'code' => '2.4',
                'number' => 4,
                'short_name' => 'Sharing of AE principles and practices',
                'name' => 'Encourage data collection, documentation and information sharing on agroecological principles and practices to foster transitions toward sustainable food systems.',
                'recommendation_id' => 2,
            ],
            [
                'code' => '3.1',
                'number' => 1,
                'short_name' => 'Advocate for diversified production systems',
                'name' => 'Raise awareness and advocate for the importance of diversified production systems and healthy diets that integrate livestock, aquaculture, cropping and agroforestry, as appropriate, to enhance resilient livelihoods and promote sustainable production for healthy diets.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '3.2',
                'number' => 2,
                'short_name' => 'Promote alternatives to chemical pesticides',
                'name' => 'Promote, based on agroecological approaches, alternatives to chemical pesticides and greater integration of biodiversity for food and agriculture and especially, encourage the removal of highly hazardous pesticides.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '3.3',
                'number' => 3,
                'short_name' => 'Responsible investment and social innovation in MSMEs',
                'name' => 'Strengthen responsible investment and social innovation in micro, small and medium-sized enterprises that support sustainable agriculture and food systems and retain value locally, especially small-scale producers and women.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '3.4',
                'number' => 4,
                'short_name' => 'Market and social innovations linking urban and rural',
                'name' => 'Support market and social innovations (including use of digital technologies) that strengthen linkages between urban communities and rural farmers by capturing a high proportion of the value of production locally.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '3.5',
                'number' => 5,
                'short_name' => 'Awareness of AE contribution to SDGs and KJWA',
                'name' => 'Raise awareness of the contribution of agroecological approaches to achieving most of the SDGs and to advancing the Koronivia Joint Work on Agriculture (KJWA) to achieve sustainable and climate-resilient food systems at the national and global levels.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '3.6',
                'number' => 6,
                'short_name' => 'Recognize value of and strengthen support for AE approaches',
                'name' => 'Consistent with national contexts, recognize the value of and strengthen support for agroecological approaches that promote recycling, regeneration of soil health, optimizing and reducing, where appropriate, reliance on external inputs.',
                'recommendation_id' => 3,
            ],
            [
                'code' => '4.1',
                'number' => 1,
                'short_name' => 'Increased resource allocation in public and private research',
                'name' => 'Considering national contexts and regulations, encourage increased resource allocation in public research and responsible investments in private research that promotes evidence-based balanced investment towards enhanced support for agroecological approaches.',
                'recommendation_id' => 4,
            ],
            [
                'code' => '4.2',
                'number' => 2,
                'short_name' => 'Transdisciplinary research and innovation platforms',
                'name' => 'Develop and support transdisciplinary research and innovation platforms that foster co-learning between researchers and practitioners, especially through farmer-to-farmer networks and communities of practice.',
                'recommendation_id' => 4,
            ],
            [
                'code' => '4.3',
                'number' => 3,
                'short_name' => 'Responsible investment in participatory research and innovation',
                'name' => 'Promote and enable, responsible investment in participatory research and innovation on agroecological approaches, especially to address the specific needs of vulnerable groups, with their active engagement.',
                'recommendation_id' => 4,
            ],
            [
                'code' => '4.5',
                'number' => 5,
                'short_name' => 'Horizontal sharing of knowledge and experiences',
                'name' => 'Support horizontal sharing of knowledge and experiences building on existing producer organizations and networks with a focus on women, youth, local and indigenous communities.',
                'recommendation_id' => 4,
            ],
            [
                'code' => '5.1',
                'number' => 1,
                'short_name' => 'Property rights for small-scale producers and indigenous peoples',
                'name' => 'Embed property rights for small-scale producers and indigenous peoples through formal legal and regulatory frameworks.',
                'recommendation_id' => 5,
            ],
            [
                'code' => '5.2',
                'number' => 2,
                'short_name' => 'Participation of marginalized and vulnerable groups',
                'name' => 'Ensure participation of marginalized and vulnerable groups at all levels of decision-making in the food system',
                'recommendation_id' => 5,
            ],
            [
                'code' => '5.3',
                'number' => 3,
                'short_name' => 'Empowerment of women small-scale food producers and family farmers',
                'name' => 'Promote the empowerment of women, particularly small-scale food producers and family farmers, and their organizations, by supporting collective action, negotiation and leadership skills, to increase access to and equity in the control over land and natural resources, according to national legislation. ',
                'recommendation_id' => 5,
            ],
            [
                'code' => '5.4',
                'number' => 4,
                'short_name' => 'Linkages between urban communities and food production systems',
                'name' => 'Strengthen linkages between urban communities and food production systems that favour transitions towards sustainable food systems by including consumer cooperatives and multi-stakeholder platforms focused on local and regional markets.',
                'recommendation_id' => 5,
            ],
        ]);
    }
}
