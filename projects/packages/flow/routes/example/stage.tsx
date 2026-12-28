import { useParams } from '@wordpress/route';
import { FlowEditor } from '../../src/ui/components/flow-editor';
import '../../src/ui/style.scss';

function ExampleStage() {
	const { exampleId } = useParams( { from: '/example/$exampleId' } );
	return <FlowEditor exampleId={ exampleId } />;
}

export const stage = ExampleStage;
